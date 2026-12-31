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

use AdvisingApp\Ai\Actions\IssueEmployeeAdvisorEmbedTokens;
use AdvisingApp\Ai\Actions\RefreshEmployeeAdvisorEmbedTokens;
use AdvisingApp\Ai\Exceptions\EmployeeAdvisorEmbed\AiConsentRequiredException;
use AdvisingApp\Ai\Exceptions\EmployeeAdvisorEmbed\EmployeeAdvisorAccessDeniedException;
use AdvisingApp\Ai\Exceptions\EmployeeAdvisorEmbed\RefreshTokenAbilityMissingException;
use AdvisingApp\Ai\Exceptions\EmployeeAdvisorEmbed\RefreshTokenAlreadyUsedException;
use AdvisingApp\Ai\Exceptions\EmployeeAdvisorEmbed\RefreshTokenExpiredException;
use AdvisingApp\Ai\Exceptions\EmployeeAdvisorEmbed\RefreshTokenIssuedForAnotherAdvisorException;
use AdvisingApp\Ai\Exceptions\EmployeeAdvisorEmbed\RefreshTokenNotFoundException;
use AdvisingApp\Ai\Exceptions\EmployeeAdvisorEmbed\RefreshTokenNotOwnedByUserException;
use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Ai\Support\EmployeeAdvisorTokenAbility;
use AdvisingApp\Authorization\Enums\LicenseType;
use AdvisingApp\Authorization\Enums\TokenAbility;
use AdvisingApp\Consent\Models\ConsentAgreement;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

use function Tests\withAiConsent;

$permittedUser = fn (): User => withAiConsent(user(
    licenses: LicenseType::ConversationalAi,
    permissions: ['assistant.view-any', 'assistant.*.view'],
));

it('rotates the tokens and authenticates the user', function () use ($permittedUser): void {
    $user = $permittedUser();
    $advisor = AiAssistant::factory()->create();
    $oldTokens = app(IssueEmployeeAdvisorEmbedTokens::class)($user, $advisor);

    expect(auth()->guard('web')->check())->toBeFalse();

    $newTokens = app(RefreshEmployeeAdvisorEmbedTokens::class)($oldTokens['refresh_token']->plainTextToken, $advisor);

    $newAccessToken = PersonalAccessToken::findToken($newTokens['access_token']->plainTextToken);
    $newRefreshToken = PersonalAccessToken::findToken($newTokens['refresh_token']->plainTextToken);

    expect(auth()->guard('web')->user()?->is($user))->toBeTrue()
        ->and(PersonalAccessToken::findToken($oldTokens['refresh_token']->plainTextToken))->toBeNull()
        ->and($newAccessToken?->can(TokenAbility::AccessEmployeeAdvisorApi->value))->toBeTrue()
        ->and($newAccessToken?->can(EmployeeAdvisorTokenAbility::forAdvisor($advisor)))->toBeTrue()
        ->and($newRefreshToken?->can(TokenAbility::IssueEmployeeAdvisorAccessToken->value))->toBeTrue()
        ->and($newRefreshToken?->can(EmployeeAdvisorTokenAbility::forAdvisor($advisor)))->toBeTrue();
});

it('does not revoke the tokens of the user\'s other sessions', function () use ($permittedUser): void {
    $user = $permittedUser();
    $advisor = AiAssistant::factory()->create();
    $otherSessionTokens = app(IssueEmployeeAdvisorEmbedTokens::class)($user, $advisor);
    $tokens = app(IssueEmployeeAdvisorEmbedTokens::class)($user, $advisor);

    app(RefreshEmployeeAdvisorEmbedTokens::class)($tokens['refresh_token']->plainTextToken, $advisor);

    expect(PersonalAccessToken::findToken($otherSessionTokens['access_token']->plainTextToken))->not->toBeNull()
        ->and(PersonalAccessToken::findToken($otherSessionTokens['refresh_token']->plainTextToken))->not->toBeNull();
});

it('rejects a token that cannot be refreshed', function (Closure $makeRefreshToken, string $exception): void {
    $advisor = AiAssistant::factory()->create();
    $refreshToken = $makeRefreshToken($advisor);

    expect(fn () => app(RefreshEmployeeAdvisorEmbedTokens::class)($refreshToken, $advisor))->toThrow($exception)
        ->and(auth()->guard('web')->check())->toBeFalse();
})->with([
    'unknown' => [
        fn (AiAssistant $advisor): string => '1|not-a-real-token',
        RefreshTokenNotFoundException::class,
    ],
    'empty' => [
        fn (AiAssistant $advisor): string => '',
        RefreshTokenNotFoundException::class,
    ],
    'with an ID that is not a number' => [
        fn (AiAssistant $advisor): string => 'abc|not-a-real-token',
        RefreshTokenNotFoundException::class,
    ],
    'with an ID that is out of range' => [
        fn (AiAssistant $advisor): string => '99999999999999999999|not-a-real-token',
        RefreshTokenNotFoundException::class,
    ],
    'an access token' => [
        fn (AiAssistant $advisor): string => app(IssueEmployeeAdvisorEmbedTokens::class)($permittedUser(), $advisor)['access_token']->plainTextToken,
        RefreshTokenAbilityMissingException::class,
    ],
    'a Customer Advisor refresh token' => [
        fn (AiAssistant $advisor): string => Student::factory()->create()
            ->createToken('customer_advisor_refresh_token', [TokenAbility::IssueCustomerAdvisorAccessToken], now()->addDays(3))
            ->plainTextToken,
        RefreshTokenAbilityMissingException::class,
    ],
    'issued for another advisor' => [
        fn (AiAssistant $advisor): string => app(IssueEmployeeAdvisorEmbedTokens::class)($permittedUser(), AiAssistant::factory()->create())['refresh_token']->plainTextToken,
        RefreshTokenIssuedForAnotherAdvisorException::class,
    ],
    'expired' => [
        fn (AiAssistant $advisor): string => $permittedUser()
            ->createToken(IssueEmployeeAdvisorEmbedTokens::REFRESH_TOKEN_NAME, [TokenAbility::IssueEmployeeAdvisorAccessToken, EmployeeAdvisorTokenAbility::forAdvisor($advisor)], now()->subMinute())
            ->plainTextToken,
        RefreshTokenExpiredException::class,
    ],
    'not owned by a user' => [
        fn (AiAssistant $advisor): string => Student::factory()->create()
            ->createToken(IssueEmployeeAdvisorEmbedTokens::REFRESH_TOKEN_NAME, [TokenAbility::IssueEmployeeAdvisorAccessToken, EmployeeAdvisorTokenAbility::forAdvisor($advisor)], now()->addDays(3))
            ->plainTextToken,
        RefreshTokenNotOwnedByUserException::class,
    ],
]);

it('does not refresh, or change any tokens, once the user may no longer use the advisor', function (): void {
    $user = user(permissions: ['assistant.view-any', 'assistant.*.view']);
    $advisor = AiAssistant::factory()->create();
    $tokens = app(IssueEmployeeAdvisorEmbedTokens::class)($user, $advisor);

    expect(fn () => app(RefreshEmployeeAdvisorEmbedTokens::class)($tokens['refresh_token']->plainTextToken, $advisor))->toThrow(EmployeeAdvisorAccessDeniedException::class)
        ->and(auth()->guard('web')->check())->toBeFalse()
        ->and(PersonalAccessToken::findToken($tokens['refresh_token']->plainTextToken))->not->toBeNull()
        ->and(PersonalAccessToken::findToken($tokens['access_token']->plainTextToken))->not->toBeNull();
});

it('does not refresh, or change any tokens, until the user has accepted the AI consent agreement', function (): void {
    $user = user(licenses: LicenseType::ConversationalAi, permissions: ['assistant.view-any', 'assistant.*.view']);
    $advisor = AiAssistant::factory()->create();
    $tokens = app(IssueEmployeeAdvisorEmbedTokens::class)($user, $advisor);
    ConsentAgreement::factory()->azureOpenAi()->create();

    expect(fn () => app(RefreshEmployeeAdvisorEmbedTokens::class)($tokens['refresh_token']->plainTextToken, $advisor))->toThrow(AiConsentRequiredException::class)
        ->and(auth()->guard('web')->check())->toBeFalse()
        ->and(PersonalAccessToken::findToken($tokens['refresh_token']->plainTextToken))->not->toBeNull()
        ->and(PersonalAccessToken::findToken($tokens['access_token']->plainTextToken))->not->toBeNull();
});

it('does not refresh when another request uses the refresh token first', function () use ($permittedUser): void {
    $user = $permittedUser();
    $advisor = AiAssistant::factory()->create();
    $tokens = app(IssueEmployeeAdvisorEmbedTokens::class)($user, $advisor);

    // Simulates a concurrent request deleting the refresh token after this one has loaded it.
    PersonalAccessToken::retrieved(function (PersonalAccessToken $token): void {
        PersonalAccessToken::query()->whereKey($token->getKey())->delete();
    });

    expect(fn () => app(RefreshEmployeeAdvisorEmbedTokens::class)($tokens['refresh_token']->plainTextToken, $advisor))->toThrow(RefreshTokenAlreadyUsedException::class)
        ->and(auth()->guard('web')->check())->toBeFalse()
        ->and($user->tokens()->where('name', IssueEmployeeAdvisorEmbedTokens::REFRESH_TOKEN_NAME)->count())->toBe(0);
});
