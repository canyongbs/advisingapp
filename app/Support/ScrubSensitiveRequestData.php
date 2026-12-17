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

namespace App\Support;

use Sentry\Event;

class ScrubSensitiveRequestData
{
    private const SECRET_STORAGE_PATH = '/widgets/forms/store-secret';

    private const SECRET_REVEAL_PATH = '/submission-secrets/reveal';

    public static function handle(Event $event): ?Event
    {
        $request = $event->getRequest();
        $url = $request['url'] ?? null;

        if (! is_string($url)) {
            return $event;
        }

        $path = parse_url($url, PHP_URL_PATH);

        if (! is_string($path)) {
            return $event;
        }

        $path = rtrim(rawurldecode($path), '/');

        if ($path === self::SECRET_REVEAL_PATH) {
            return null;
        }

        if ($path !== self::SECRET_STORAGE_PATH) {
            return $event;
        }

        $data = $request['data'] ?? null;

        if (is_array($data)) {
            if (array_key_exists('value', $data)) {
                $data['value'] = '[Filtered]';
            }

            $request['data'] = $data;
        } elseif (! is_null($data)) {
            $request['data'] = '[Filtered]';
        }

        $event->setRequest($request);

        return $event;
    }
}
