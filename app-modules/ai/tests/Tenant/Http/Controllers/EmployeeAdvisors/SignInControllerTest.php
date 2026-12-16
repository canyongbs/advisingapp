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
use AdvisingApp\Ai\Actions\IssueEmployeeAdvisorSignInCode;
use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Ai\Support\EmployeeAdvisorRefreshTokenCookie;
use AdvisingApp\Ai\Support\EmployeeAdvisorTokenAbility;
use AdvisingApp\Authorization\Enums\LicenseType;
use AdvisingApp\Authorization\Enums\TokenAbility;
use App\Features\EmployeeAdvisorEmbedFeature;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;
use function Pest\Laravel\withHeader;

beforeEach(function (): void {
    EmployeeAdvisorEmbedFeature::activate();

    withHeader('Origin', 'https://intranet.example.edu');
});

$permittedUser = fn (): User => user(
    licenses: LicenseType::ConversationalAi,
    permissions: ['assistant.view-any', 'assistant.*.view'],
);

$signInUrl = fn (AiAssistant $advisor): string => route('widgets.ai.employee-advisors.api.authentication.sign-in', ['advisor' => $advisor]);

it('exchanges the sign-in code for an access token and a partitioned refresh token cookie', function () use ($permittedUser, $signInUrl): void {
    $user = $permittedUser();
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $signInCode = app(IssueEmployeeAdvisorSignInCode::class)($user, $advisor)->plainTextToken;

    $response = postJson($signInUrl($advisor), ['sign_in_code' => $signInCode])
        ->assertSuccessful()
        ->assertCookie(EmployeeAdvisorRefreshTokenCookie::NAME)
        ->assertJsonPath('user_id', $user->getKey());

    $accessToken = PersonalAccessToken::findToken($response->json('access_token'));
    $refreshTokenCookie = $response->getCookie(EmployeeAdvisorRefreshTokenCookie::NAME);
    $refreshToken = PersonalAccessToken::findToken($refreshTokenCookie->getValue());

    expect($accessToken?->tokenable?->is($user))->toBeTrue()
        ->and($accessToken->can(TokenAbility::AccessEmployeeAdvisorApi->value))->toBeTrue()
        ->and($accessToken->can(EmployeeAdvisorTokenAbility::forAdvisor($advisor)))->toBeTrue()
        ->and($refreshToken?->name)->toBe(IssueEmployeeAdvisorEmbedTokens::REFRESH_TOKEN_NAME)
        ->and($refreshTokenCookie->isPartitioned())->toBeTrue()
        ->and($refreshTokenCookie->isHttpOnly())->toBeTrue()
        ->and($refreshTokenCookie->isSecure())->toBeTrue()
        ->and($refreshTokenCookie->getSameSite())->toBe('none')
        ->and($refreshTokenCookie->getPath())->toBe("/widgets/ai/employee-advisors/api/{$advisor->getKey()}")
        ->and(PersonalAccessToken::findToken($signInCode))->toBeNull();
});

it('does not accept a sign-in code twice', function () use ($permittedUser, $signInUrl): void {
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $signInCode = app(IssueEmployeeAdvisorSignInCode::class)($permittedUser(), $advisor)->plainTextToken;

    postJson($signInUrl($advisor), ['sign_in_code' => $signInCode])->assertSuccessful();

    postJson($signInUrl($advisor), ['sign_in_code' => $signInCode])
        ->assertUnauthorized()
        ->assertExactJson(['error' => 'Unauthorized'])
        ->assertCookieMissing(EmployeeAdvisorRefreshTokenCookie::NAME);
});

it('does not accept a sign-in code after it expires', function () use ($permittedUser, $signInUrl): void {
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $signInCode = app(IssueEmployeeAdvisorSignInCode::class)($permittedUser(), $advisor)->plainTextToken;

    travel(2)->minutes();

    postJson($signInUrl($advisor), ['sign_in_code' => $signInCode])
        ->assertUnauthorized()
        ->assertCookieMissing(EmployeeAdvisorRefreshTokenCookie::NAME);
});

it('does not accept, or use, a sign-in code issued for another advisor', function () use ($permittedUser, $signInUrl): void {
    $signInCode = app(IssueEmployeeAdvisorSignInCode::class)($permittedUser(), AiAssistant::factory()->embedEnabled()->create())->plainTextToken;

    postJson($signInUrl(AiAssistant::factory()->embedEnabled()->create()), ['sign_in_code' => $signInCode])
        ->assertUnauthorized()
        ->assertCookieMissing(EmployeeAdvisorRefreshTokenCookie::NAME);

    expect(PersonalAccessToken::findToken($signInCode))->not->toBeNull();
});

it('does not accept an access token as a sign-in code', function () use ($permittedUser, $signInUrl): void {
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $accessToken = app(IssueEmployeeAdvisorEmbedTokens::class)($permittedUser(), $advisor)['access_token']->plainTextToken;

    postJson($signInUrl($advisor), ['sign_in_code' => $accessToken])
        ->assertUnauthorized()
        ->assertCookieMissing(EmployeeAdvisorRefreshTokenCookie::NAME);
});

it('does not accept a malformed sign-in code', function (string $signInCode) use ($signInUrl): void {
    postJson($signInUrl(AiAssistant::factory()->embedEnabled()->create()), ['sign_in_code' => $signInCode])
        ->assertUnauthorized()
        ->assertExactJson(['error' => 'Unauthorized'])
        ->assertCookieMissing(EmployeeAdvisorRefreshTokenCookie::NAME);
})->with([
    'with an ID that is not a number' => ['abc|not-a-real-token'],
    'with an ID that is out of range' => ['99999999999999999999|not-a-real-token'],
]);

it('requires a sign-in code', function () use ($signInUrl): void {
    postJson($signInUrl(AiAssistant::factory()->embedEnabled()->create()))
        ->assertJsonValidationErrors(['sign_in_code' => 'required']);
});

it('is not found, and does not use the sign-in code, when the `EmployeeAdvisorEmbedFeature` flag is inactive', function () use ($permittedUser, $signInUrl): void {
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $signInCode = app(IssueEmployeeAdvisorSignInCode::class)($permittedUser(), $advisor)->plainTextToken;

    EmployeeAdvisorEmbedFeature::deactivate();

    postJson($signInUrl($advisor), ['sign_in_code' => $signInCode])
        ->assertNotFound()
        ->assertCookieMissing(EmployeeAdvisorRefreshTokenCookie::NAME);

    expect(PersonalAccessToken::findToken($signInCode))->not->toBeNull();
});
