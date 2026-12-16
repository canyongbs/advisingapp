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
use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Ai\Support\EmployeeAdvisorRefreshTokenCookie;
use AdvisingApp\Authorization\Enums\LicenseType;
use AdvisingApp\Authorization\Enums\TokenAbility;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

$requestWithRefreshToken = function (?string $refreshToken): Request {
    $request = Request::create('/', 'POST');

    if (filled($refreshToken)) {
        $request->cookies->set(EmployeeAdvisorRefreshTokenCookie::NAME, $refreshToken);
    }

    return $request;
};

$permittedUser = fn (): User => user(
    licenses: LicenseType::ConversationalAi,
    permissions: ['assistant.view-any', 'assistant.*.view'],
);

it('rotates the tokens and authenticates the user', function () use ($requestWithRefreshToken, $permittedUser): void {
    $user = $permittedUser();
    $advisor = AiAssistant::factory()->create();
    $oldTokens = app(IssueEmployeeAdvisorEmbedTokens::class)($user);

    expect(auth()->guard('web')->check())->toBeFalse();

    $newTokens = app(RefreshEmployeeAdvisorEmbedTokens::class)(
        $requestWithRefreshToken($oldTokens['refresh_token']->plainTextToken),
        $advisor,
    );

    expect($newTokens)->toBeArray()
        ->and(auth()->guard('web')->user()?->is($user))->toBeTrue()
        ->and(PersonalAccessToken::findToken($oldTokens['refresh_token']->plainTextToken))->toBeNull()
        ->and(PersonalAccessToken::findToken($newTokens['access_token']->plainTextToken)?->can(TokenAbility::AccessEmployeeAdvisorApi->value))->toBeTrue()
        ->and(PersonalAccessToken::findToken($newTokens['refresh_token']->plainTextToken)?->can(TokenAbility::IssueEmployeeAdvisorAccessToken->value))->toBeTrue();
});

it('does not revoke the tokens of the user\'s other sessions', function () use ($requestWithRefreshToken, $permittedUser): void {
    $user = $permittedUser();
    $advisor = AiAssistant::factory()->create();
    $otherSessionTokens = app(IssueEmployeeAdvisorEmbedTokens::class)($user);
    $tokens = app(IssueEmployeeAdvisorEmbedTokens::class)($user);

    app(RefreshEmployeeAdvisorEmbedTokens::class)($requestWithRefreshToken($tokens['refresh_token']->plainTextToken), $advisor);

    expect(PersonalAccessToken::findToken($otherSessionTokens['access_token']->plainTextToken))->not->toBeNull()
        ->and(PersonalAccessToken::findToken($otherSessionTokens['refresh_token']->plainTextToken))->not->toBeNull();
});

it('does not refresh without a valid refresh token', function (Closure $makeRefreshToken) use ($requestWithRefreshToken): void {
    $advisor = AiAssistant::factory()->create();

    expect(app(RefreshEmployeeAdvisorEmbedTokens::class)($requestWithRefreshToken($makeRefreshToken()), $advisor))->toBeNull()
        ->and(auth()->guard('web')->check())->toBeFalse();
})->with([
    'missing' => fn (): ?string => null,
    'unknown' => fn (): string => '1|not-a-real-token',
    'expired' => fn (): string => User::factory()->create()
        ->createToken(IssueEmployeeAdvisorEmbedTokens::REFRESH_TOKEN_NAME, [TokenAbility::IssueEmployeeAdvisorAccessToken], now()->subMinute())
        ->plainTextToken,
    'an access token' => fn (): string => User::factory()->create()
        ->createToken(IssueEmployeeAdvisorEmbedTokens::ACCESS_TOKEN_NAME, [TokenAbility::AccessEmployeeAdvisorApi], now()->addMinutes(15))
        ->plainTextToken,
    'a Customer Advisor refresh token' => fn (): string => Student::factory()->create()
        ->createToken('customer_advisor_refresh_token', [TokenAbility::IssueCustomerAdvisorAccessToken], now()->addDays(3))
        ->plainTextToken,
]);

it('does not refresh, or change any tokens, once the user may no longer use the advisor', function () use ($requestWithRefreshToken): void {
    $user = user(permissions: ['assistant.view-any', 'assistant.*.view']);
    $advisor = AiAssistant::factory()->create();
    $tokens = app(IssueEmployeeAdvisorEmbedTokens::class)($user);

    expect(app(RefreshEmployeeAdvisorEmbedTokens::class)($requestWithRefreshToken($tokens['refresh_token']->plainTextToken), $advisor))->toBeNull()
        ->and(auth()->guard('web')->check())->toBeFalse()
        ->and(PersonalAccessToken::findToken($tokens['refresh_token']->plainTextToken))->not->toBeNull()
        ->and(PersonalAccessToken::findToken($tokens['access_token']->plainTextToken))->not->toBeNull();
});

it('does not refresh when another request uses the refresh token first', function () use ($requestWithRefreshToken, $permittedUser): void {
    $user = $permittedUser();
    $advisor = AiAssistant::factory()->create();
    $tokens = app(IssueEmployeeAdvisorEmbedTokens::class)($user);

    // Simulates a concurrent request deleting the refresh token after this one has loaded it.
    PersonalAccessToken::retrieved(function (PersonalAccessToken $token): void {
        PersonalAccessToken::query()->whereKey($token->getKey())->delete();
    });

    expect(app(RefreshEmployeeAdvisorEmbedTokens::class)($requestWithRefreshToken($tokens['refresh_token']->plainTextToken), $advisor))->toBeNull()
        ->and(auth()->guard('web')->check())->toBeFalse()
        ->and($user->tokens()->where('name', IssueEmployeeAdvisorEmbedTokens::REFRESH_TOKEN_NAME)->count())->toBe(0);
});
