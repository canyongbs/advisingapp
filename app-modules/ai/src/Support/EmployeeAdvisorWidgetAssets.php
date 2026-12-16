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

namespace AdvisingApp\Ai\Support;

use Exception;
use Illuminate\Support\Facades\Storage;

/**
 * Reads the build of the Employee Advisor widget, which `npm run build:widgets` writes to the
 * `public` disk.
 */
class EmployeeAdvisorWidgetAssets
{
    public const DIRECTORY = 'widgets/ai/employee-advisors';

    public static function loaderFile(): string
    {
        return self::manifest()['src/loader.js']['file'];
    }

    public static function widgetFile(): string
    {
        return self::manifest()['src/widget.js']['file'];
    }

    /**
     * @return array<string, array{file: string}>
     */
    protected static function manifest(): array
    {
        $manifest = Storage::disk('public')->get(self::DIRECTORY . '/.vite/manifest.json');

        if (is_null($manifest)) {
            throw new Exception('The Employee Advisor widget has not been built.');
        }

        $manifest = json_decode($manifest, true, 512, JSON_THROW_ON_ERROR);

        assert(is_array($manifest));

        return $manifest;
    }
}
