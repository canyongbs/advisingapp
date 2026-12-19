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

namespace AdvisingApp\Ai\Http\Controllers\CustomerAdvisors\Concerns;

use AdvisingApp\Authorization\Enums\TokenAbility;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Support\PersonalAccessTokenFinder;
use Illuminate\Http\Request;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

trait CanRefreshCustomerAdvisorTokens
{
    /**
     * @return array{access_token: NewAccessToken, refresh_token: NewAccessToken}|null
     */
    protected function refreshFromRequest(Request $request): ?array
    {
        $refreshTokenValue = $request->cookie('advising_app_customer_advisor_refresh_token');

        if (! $refreshTokenValue) {
            return null;
        }

        $refreshToken = PersonalAccessTokenFinder::find($refreshTokenValue);

        if (! $refreshToken || ! $refreshToken->can(TokenAbility::IssueCustomerAdvisorAccessToken->value)) {
            return null;
        }

        if ($refreshToken->expires_at && $refreshToken->expires_at->isPast()) {
            return null;
        }

        $educatable = $refreshToken->tokenable;

        if (! $educatable instanceof Student && ! $educatable instanceof Prospect) {
            return null;
        }

        // A token issued before the student was archived must not still be refreshable.
        if ($educatable instanceof Student && $educatable->isArchived()) {
            return null;
        }

        // Invalidate current refresh token
        $refreshToken->delete();

        // Invalidate any existing access tokens
        PersonalAccessToken::where('tokenable_type', $educatable->getMorphClass())
            ->where('tokenable_id', $educatable->getKey())
            ->where('name', 'customer_advisor_access_token')
            ->delete();

        // Generate new tokens
        return [
            'access_token' => $educatable->createToken('customer_advisor_access_token', [TokenAbility::AccessCustomerAdvisorApi], now()->addMinutes(15)),
            'refresh_token' => $educatable->createToken('customer_advisor_refresh_token', [TokenAbility::IssueCustomerAdvisorAccessToken], now()->addDays(3)),
        ];
    }
}
