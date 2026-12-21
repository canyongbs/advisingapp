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
use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Ai\Support\EmployeeAdvisorRefreshTokenCookie;
use AdvisingApp\Authorization\Enums\LicenseType;
use App\Features\EmployeeAdvisorEmbedFeature;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\postJson;
use function Pest\Laravel\withCookie;
use function Pest\Laravel\withHeader;

beforeEach(function (): void {
    EmployeeAdvisorEmbedFeature::activate();

    withHeader('Origin', 'https://intranet.example.edu');
});

$refreshUrl = fn (AiAssistant $advisor): string => route('widgets.ai.employee-advisors.api.authentication.refresh', ['advisor' => $advisor]);

it('issues a new access token and rotates the refresh token cookie', function () use ($refreshUrl): void {
    $user = user(
        licenses: LicenseType::ConversationalAi,
        permissions: ['assistant.view-any', 'assistant.*.view'],
    );
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $tokens = app(IssueEmployeeAdvisorEmbedTokens::class)($user, $advisor);

    $response = withCookie(EmployeeAdvisorRefreshTokenCookie::NAME, $tokens['refresh_token']->plainTextToken)
        ->withCredentials()
        ->postJson($refreshUrl($advisor))
        ->assertSuccessful()
        ->assertJsonPath('user_id', $user->getKey());

    $newRefreshTokenCookie = $response->getCookie(EmployeeAdvisorRefreshTokenCookie::NAME);
    $newRefreshToken = $newRefreshTokenCookie?->getValue();

    expect(PersonalAccessToken::findToken($response->json('access_token'))?->tokenable?->is($user))->toBeTrue()
        ->and($newRefreshToken)->not->toBe($tokens['refresh_token']->plainTextToken)
        ->and(PersonalAccessToken::findToken($newRefreshToken)?->tokenable?->is($user))->toBeTrue()
        ->and($newRefreshTokenCookie?->getPath())->toBe("/widgets/ai/employee-advisors/api/{$advisor->getKey()}")
        ->and($newRefreshTokenCookie?->isPartitioned())->toBeTrue();
});

it('is unauthorized without a refresh token cookie', function () use ($refreshUrl): void {
    postJson($refreshUrl(AiAssistant::factory()->embedEnabled()->create()))
        ->assertUnauthorized()
        ->assertCookieMissing(EmployeeAdvisorRefreshTokenCookie::NAME);
});

it('is unauthorized with a refresh token that cannot be refreshed', function () use ($refreshUrl): void {
    withCookie(EmployeeAdvisorRefreshTokenCookie::NAME, '1|not-a-real-token')
        ->withCredentials()
        ->postJson($refreshUrl(AiAssistant::factory()->embedEnabled()->create()))
        ->assertUnauthorized()
        ->assertExactJson(['error' => 'Unauthorized'])
        ->assertCookieMissing(EmployeeAdvisorRefreshTokenCookie::NAME);
});

it('is not found, and does not use the refresh token, when the `EmployeeAdvisorEmbedFeature` flag is inactive', function () use ($refreshUrl): void {
    $user = user(
        licenses: LicenseType::ConversationalAi,
        permissions: ['assistant.view-any', 'assistant.*.view'],
    );
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $tokens = app(IssueEmployeeAdvisorEmbedTokens::class)($user, $advisor);

    EmployeeAdvisorEmbedFeature::deactivate();

    withCookie(EmployeeAdvisorRefreshTokenCookie::NAME, $tokens['refresh_token']->plainTextToken)
        ->withCredentials()
        ->postJson($refreshUrl($advisor))
        ->assertNotFound()
        ->assertHeaderMissing('Access-Control-Allow-Origin')
        ->assertCookieMissing(EmployeeAdvisorRefreshTokenCookie::NAME);

    expect(PersonalAccessToken::findToken($tokens['refresh_token']->plainTextToken))->not->toBeNull()
        ->and($user->tokens()->count())->toBe(2);
});
