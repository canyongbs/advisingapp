<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Advising App® is licensed under the Elastic License 2.0. For more details,
    see https://github.com/canyongbs/advisingapp/blob/main/LICENSE.

    Notice:

    - You may not provide the software to third parties as a hosted or managed
      service, where the service provides users with access to any substantial set of
      the features or functionality of the software.
    - You may not move, change, disable, or circumvent the license key functionality
      in the software, and you may not remove or obscure any functionality in the
      software that is protected by the license key.
    - You may not alter, remove, or obscure any licensing, copyright, or other notices
      of the licensor in the software. Any use of the licensor’s trademarks is subject
      to applicable law.
    - Canyon GBS Inc. respects the intellectual property rights of others and expects the
      same in return. Canyon GBS® and Advising App® are registered trademarks of
      Canyon GBS Inc., and we are committed to enforcing and protecting our trademarks
      vigorously.
    - The software solution, including services, infrastructure, and code, is offered as a
      Software as a Service (SaaS) by Canyon GBS Inc.
    - Use of this software implies agreement to the license terms and conditions as stated
      in the Elastic License 2.0.

    For more information or inquiries please visit our website at
    https://www.canyongbs.com or contact us via email at legal@canyongbs.com.

</COPYRIGHT>
*/

namespace App\Actions;

use App\Exceptions\CouldNotConnectToApidapterException;
use App\Models\Tenant;
use App\Settings\ApidapterSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Connects the current tenant to an Apidapter connector with a connection code
 * from Apidapter. The code is the path of a signed Apidapter URL; it is always
 * sent to the configured Apidapter URL, never to a host taken from the code.
 * Only a hash of the key Apidapter returns is kept.
 */
class ConnectToApidapter
{
    public const int TIMEOUT_SECONDS = 10;

    public const int CONNECT_TIMEOUT_SECONDS = 5;

    private const string CODE_PATTERN = '#^/api/connectors/(?<connector>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/connect\?(?:[^&]*&)*signature=[^&]+#i';

    public function __construct(private readonly ApidapterSettings $settings) {}

    /**
     * @throws CouldNotConnectToApidapterException
     */
    public function __invoke(string $code): void
    {
        $code = trim($code);

        // A code is only ever a path, so anything that could point a request elsewhere is refused before sending it.
        if (
            preg_match('#://|//|\.\.|\\\\|@|\s#', $code) === 1
            || preg_match(self::CODE_PATTERN, $code, $matches) !== 1
        ) {
            throw new CouldNotConnectToApidapterException('This is not an Apidapter connection code. Copy the whole code from the connector in Apidapter and try again.');
        }

        $apidapterUrl = rtrim((string) config('services.apidapter.url'), '/');

        if (blank($apidapterUrl)) {
            throw new CouldNotConnectToApidapterException('Apidapter is not set up for this instance. Contact support.');
        }

        $tenantUrl = 'https://' . Tenant::current()?->domain;

        try {
            $response = Http::acceptJson()
                ->timeout(self::TIMEOUT_SECONDS)
                ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->withoutRedirecting()
                // Local instances use self-signed certificates, as with connecting Olympus.
                ->withOptions(app()->isLocal() ? ['verify' => false] : [])
                ->post($apidapterUrl . $code, ['url' => $tenantUrl]);
        } catch (ConnectionException) {
            throw new CouldNotConnectToApidapterException('Apidapter could not be reached. Try again shortly.');
        }

        if ($response->forbidden()) {
            throw new CouldNotConnectToApidapterException('This connection code has expired, has already been used, or was replaced by a newer one. Generate a new code in Apidapter and try again.');
        }

        if ($response->unprocessableEntity()) {
            throw new CouldNotConnectToApidapterException('This connection code is for a different tenant. Check that the connector in Apidapter is for this tenant.');
        }

        if ($response->tooManyRequests()) {
            throw new CouldNotConnectToApidapterException('Too many attempts. Wait a minute and try again.');
        }

        $connectorId = $response->json('apidapter.connector_id');
        $key = $response->json('apidapter.key');

        if (
            ! $response->ok()
            || ! is_string($connectorId)
            || ! Str::isUuid($connectorId)
            || Str::lower($connectorId) !== Str::lower($matches['connector'])
            || ! is_string($key)
            || blank($key)
        ) {
            throw new CouldNotConnectToApidapterException('Apidapter could not connect this tenant. Try again shortly.');
        }

        $this->settings->connector_id = $connectorId;
        $this->settings->key_hash = ApidapterSettings::hashKey($key);
        $this->settings->connected_at = CarbonImmutable::now();
        $this->settings->save();
    }
}
