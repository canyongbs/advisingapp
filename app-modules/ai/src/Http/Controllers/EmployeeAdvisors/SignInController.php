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

namespace AdvisingApp\Ai\Http\Controllers\EmployeeAdvisors;

use AdvisingApp\Ai\Actions\RefreshEmployeeAdvisorEmbedTokens;
use AdvisingApp\Ai\Exceptions\EmployeeAdvisorEmbed\EmployeeAdvisorRefreshFailedException;
use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Ai\Support\EmployeeAdvisorRefreshTokenCookie;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Exchanges the code from the sign-in popup for the widget's tokens. The widget calls this from
 * the page it is embedded in, so that the browser stores the refresh token cookie for that page.
 */
class SignInController
{
    public function __invoke(Request $request, AiAssistant $advisor, RefreshEmployeeAdvisorEmbedTokens $refreshEmployeeAdvisorEmbedTokens): JsonResponse
    {
        $data = $request->validate([
            'sign_in_code' => ['required', 'string', 'max:255'],
        ]);

        try {
            $tokens = $refreshEmployeeAdvisorEmbedTokens($data['sign_in_code'], $advisor);
        } catch (EmployeeAdvisorRefreshFailedException) {
            // Every failure gets the same response, so that it reveals nothing about the code.
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        return response()
            ->json([
                'access_token' => $tokens['access_token']->plainTextToken,
                // Lets the widget tell whether someone else signed in after a session ended.
                'user_id' => $tokens['access_token']->accessToken->tokenable_id,
            ])
            ->withCookie(EmployeeAdvisorRefreshTokenCookie::make($tokens['refresh_token'], $advisor));
    }
}
