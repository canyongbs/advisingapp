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

use AdvisingApp\Ai\Models\AiAssistant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Laravel\Sanctum\NewAccessToken;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

class EmployeeAdvisorRefreshTokenCookie
{
    public const NAME = 'advising_app_employee_advisor_refresh_token';

    /**
     * The cookie is partitioned, so that the browser keeps it for the page the widget is embedded
     * in. Chrome also allows partitioned cookies when third-party cookies are blocked. It is only
     * sent to the embed endpoints of the advisor it was issued for, so that several advisors
     * embedded on the same website each keep their own sign-in.
     */
    public static function make(NewAccessToken $refreshToken, AiAssistant $advisor): SymfonyCookie
    {
        return Cookie::make(
            name: self::NAME,
            value: $refreshToken->plainTextToken,
            minutes: 60 * 24 * 3,
            path: self::path($advisor),
            secure: true,
            httpOnly: true,
            sameSite: 'none',
        )->withPartitioned();
    }

    /**
     * The path that every embed endpoint of the advisor is under.
     */
    public static function path(AiAssistant $advisor): string
    {
        return dirname((string) parse_url(route('widgets.ai.employee-advisors.api.entry', ['advisor' => $advisor]), PHP_URL_PATH));
    }

    /**
     * Returns the refresh token sent with the request, ignoring a cookie sent as an array.
     */
    public static function fromRequest(Request $request): ?string
    {
        $value = $request->cookie(self::NAME);

        return is_string($value) ? $value : null;
    }
}
