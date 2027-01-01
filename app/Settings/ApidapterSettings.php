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

namespace App\Settings;

use Carbon\CarbonImmutable;
use Spatie\LaravelSettings\Settings;

/**
 * This tenant's connection to an Apidapter connector. Only an encrypted
 * SHA-512 hash of the key Apidapter issued is kept, so the key itself is
 * never stored here.
 */
class ApidapterSettings extends Settings
{
    public ?string $connector_id = null;

    public ?string $key_hash = null;

    public ?CarbonImmutable $connected_at = null;

    public static function group(): string
    {
        return 'apidapter';
    }

    /**
     * @return string[]
     */
    public static function encrypted(): array
    {
        return [
            'key_hash',
        ];
    }

    public static function hashKey(string $key): string
    {
        return hash('sha512', $key);
    }

    public function isConnected(): bool
    {
        return filled($this->key_hash);
    }

    /**
     * Forgets the connection, so the key Apidapter holds stops working.
     */
    public function disconnect(): void
    {
        $this->connector_id = null;
        $this->key_hash = null;
        $this->connected_at = null;
        $this->save();
    }

    /**
     * Whether a key is the one Apidapter issued to this tenant.
     */
    public function isKey(string $key): bool
    {
        return filled($this->key_hash) && hash_equals($this->key_hash, self::hashKey($key));
    }
}
