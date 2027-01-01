<?php

/*
<COPYRIGHT>

    Copyright © 2016-2027, Canyon GBS Inc. All rights reserved.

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

use AdvisingApp\Ai\Exceptions\EmployeeAdvisorEmbed\AiConsentRequiredException;
use AdvisingApp\Ai\Exceptions\EmployeeAdvisorEmbed\EmployeeAdvisorAccessDeniedException;
use AdvisingApp\Ai\Exceptions\EmployeeAdvisorEmbed\EmployeeAdvisorRefreshFailedException;
use AdvisingApp\Ai\Exceptions\EmployeeAdvisorEmbed\RefreshTokenAbilityMissingException;
use AdvisingApp\Ai\Exceptions\EmployeeAdvisorEmbed\RefreshTokenAlreadyUsedException;
use AdvisingApp\Ai\Exceptions\EmployeeAdvisorEmbed\RefreshTokenExpiredException;
use AdvisingApp\Ai\Exceptions\EmployeeAdvisorEmbed\RefreshTokenIssuedForAnotherAdvisorException;
use AdvisingApp\Ai\Exceptions\EmployeeAdvisorEmbed\RefreshTokenNotFoundException;
use AdvisingApp\Ai\Exceptions\EmployeeAdvisorEmbed\RefreshTokenNotOwnedByUserException;
use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Ai\Support\EmployeeAdvisorTokenAbility;
use AdvisingApp\Authorization\Enums\TokenAbility;
use App\Models\User;
use App\Support\PersonalAccessTokenFinder;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

class RefreshEmployeeAdvisorEmbedTokens
{
    public function __construct(
        protected CanAccessEmployeeAdvisor $canAccessEmployeeAdvisor,
        protected GetAiConsentAgreement $getAiConsentAgreement,
        protected IssueEmployeeAdvisorEmbedTokens $issueEmployeeAdvisorEmbedTokens,
    ) {}

    /**
     * Exchanges a refresh token for new tokens and authenticates its user on the `web` guard for
     * the rest of the request. On failure, no tokens change and no user is left authenticated.
     *
     * @throws EmployeeAdvisorRefreshFailedException
     *
     * @return array{access_token: NewAccessToken, refresh_token: NewAccessToken}
     */
    public function __invoke(string $refreshTokenValue, AiAssistant $advisor): array
    {
        $refreshToken = PersonalAccessTokenFinder::find($refreshTokenValue);

        if (! $refreshToken) {
            throw new RefreshTokenNotFoundException();
        }

        if (! $refreshToken->can(TokenAbility::IssueEmployeeAdvisorAccessToken->value)) {
            throw new RefreshTokenAbilityMissingException();
        }

        if (! $refreshToken->can(EmployeeAdvisorTokenAbility::forAdvisor($advisor))) {
            throw new RefreshTokenIssuedForAnotherAdvisorException();
        }

        if ($refreshToken->expires_at?->isPast()) {
            throw new RefreshTokenExpiredException();
        }

        $user = $refreshToken->tokenable;

        if (! $user instanceof User) {
            throw new RefreshTokenNotOwnedByUserException();
        }

        auth()->guard('web')->setUser($user);

        if (! ($this->canAccessEmployeeAdvisor)($advisor)) {
            auth()->guard('web')->forgetUser();

            throw new EmployeeAdvisorAccessDeniedException();
        }

        if ($user->hasNotConsentedTo(($this->getAiConsentAgreement)())) {
            auth()->guard('web')->forgetUser();

            throw new AiConsentRequiredException();
        }

        // Only the request that actually deletes the refresh token may use it, so that two
        // requests presenting the same token at once cannot both be issued new tokens.
        $wasConsumed = PersonalAccessToken::query()
            ->whereKey($refreshToken->getKey())
            ->delete() === 1;

        if (! $wasConsumed) {
            auth()->guard('web')->forgetUser();

            throw new RefreshTokenAlreadyUsedException();
        }

        return ($this->issueEmployeeAdvisorEmbedTokens)($user, $advisor);
    }
}
