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

namespace AdvisingApp\Ai\Actions;

use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Ai\Support\EmployeeAdvisorRefreshTokenCookie;
use AdvisingApp\Authorization\Enums\TokenAbility;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

class RefreshEmployeeAdvisorEmbedTokens
{
    public function __construct(
        protected CanAccessEmployeeAdvisor $canAccessEmployeeAdvisor,
        protected IssueEmployeeAdvisorEmbedTokens $issueEmployeeAdvisorEmbedTokens,
    ) {}

    /**
     * Exchanges the refresh token cookie for new tokens and authenticates its user on the `web`
     * guard for the rest of the request. Returns null, without changing any tokens or the
     * authenticated user, if the cookie is missing or invalid, or if its user may no longer
     * use the advisor.
     *
     * @return array{access_token: NewAccessToken, refresh_token: NewAccessToken}|null
     */
    public function __invoke(Request $request, AiAssistant $advisor): ?array
    {
        $refreshTokenValue = $request->cookie(EmployeeAdvisorRefreshTokenCookie::NAME);

        if (! is_string($refreshTokenValue) || blank($refreshTokenValue)) {
            return null;
        }

        $refreshToken = PersonalAccessToken::findToken($refreshTokenValue);

        if (! $refreshToken?->can(TokenAbility::IssueEmployeeAdvisorAccessToken->value)) {
            return null;
        }

        if ($refreshToken->expires_at?->isPast()) {
            return null;
        }

        $user = $refreshToken->tokenable;

        if (! $user instanceof User) {
            return null;
        }

        auth()->guard('web')->setUser($user);

        if (! ($this->canAccessEmployeeAdvisor)($advisor)) {
            auth()->guard('web')->forgetUser();

            return null;
        }

        // Only the request that actually deletes the refresh token may use it, so that two
        // requests presenting the same token at once cannot both be issued new tokens.
        $wasConsumed = PersonalAccessToken::query()
            ->whereKey($refreshToken->getKey())
            ->delete() === 1;

        if (! $wasConsumed) {
            auth()->guard('web')->forgetUser();

            return null;
        }

        return ($this->issueEmployeeAdvisorEmbedTokens)($user);
    }
}
