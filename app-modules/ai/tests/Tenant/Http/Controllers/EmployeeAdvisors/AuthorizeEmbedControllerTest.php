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

use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Ai\Support\EmployeeAdvisorRefreshTokenCookie;
use AdvisingApp\Ai\Support\EmployeeAdvisorTokenAbility;
use AdvisingApp\Authorization\Enums\LicenseType;
use AdvisingApp\Authorization\Enums\TokenAbility;
use App\Features\EmployeeAdvisorEmbedFeature;
use App\Models\User;
use Filament\Facades\Filament;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function (): void {
    EmployeeAdvisorEmbedFeature::activate();
});

$permittedUser = fn (): User => user(
    licenses: LicenseType::ConversationalAi,
    permissions: ['assistant.view-any', 'assistant.*.view'],
);

$authorizeUrl = fn (AiAssistant $advisor, ?string $origin = 'https://intranet.example.edu'): string => route(
    'ai.employee-advisors.embed.authorize',
    ['advisor' => $advisor, 'origin' => $origin],
);

it('issues tokens and sends the access token to the embedding page', function () use ($permittedUser, $authorizeUrl): void {
    $user = $permittedUser();
    $advisor = AiAssistant::factory()->embedEnabled()->create();

    expect($user->tokens()->count())->toBe(0);

    $response = actingAs($user)
        ->get($authorizeUrl($advisor, 'https://intranet.example.edu:8443/staff/home?tab=1'))
        ->assertSuccessful()
        ->assertViewHas('targetOrigin', 'https://intranet.example.edu:8443')
        ->assertViewHas('error', null)
        ->assertCookie(EmployeeAdvisorRefreshTokenCookie::NAME);

    $accessToken = PersonalAccessToken::findToken($response->viewData('accessToken'));
    $refreshTokenCookie = $response->getCookie(EmployeeAdvisorRefreshTokenCookie::NAME);
    $refreshToken = PersonalAccessToken::findToken($refreshTokenCookie->getValue());

    expect($accessToken?->tokenable?->is($user))->toBeTrue()
        ->and($accessToken->can(TokenAbility::AccessEmployeeAdvisorApi->value))->toBeTrue()
        ->and($accessToken->can(EmployeeAdvisorTokenAbility::forAdvisor($advisor)))->toBeTrue()
        ->and($refreshToken?->tokenable?->is($user))->toBeTrue()
        ->and($refreshToken->can(TokenAbility::IssueEmployeeAdvisorAccessToken->value))->toBeTrue()
        ->and($refreshToken->can(EmployeeAdvisorTokenAbility::forAdvisor($advisor)))->toBeTrue()
        ->and($refreshTokenCookie->getPath())->toBe("/widgets/ai/employee-advisors/api/{$advisor->getKey()}");
});

it('sends a guest to the login page and returns them here afterwards', function () use ($authorizeUrl): void {
    $advisor = AiAssistant::factory()->embedEnabled()->create();

    get($authorizeUrl($advisor))
        ->assertRedirect(Filament::getLoginUrl())
        ->assertSessionHas('url.intended', $authorizeUrl($advisor));
});

it('logs out a session invalidated by a password change instead of issuing tokens', function () use ($permittedUser, $authorizeUrl): void {
    $user = $permittedUser();
    $advisor = AiAssistant::factory()->embedEnabled()->create();

    actingAs($user)
        ->withSession(['password_hash_web' => 'hash-of-a-previous-password'])
        ->get($authorizeUrl($advisor))
        ->assertRedirect(Filament::getLoginUrl())
        ->assertSessionHas('url.intended', $authorizeUrl($advisor))
        ->assertCookieMissing(EmployeeAdvisorRefreshTokenCookie::NAME);

    expect(auth()->guard('web')->check())->toBeFalse()
        ->and($user->tokens()->count())->toBe(0);
});

it('does not issue tokens when it cannot be used from the embedding page', function (Closure $makeAdvisor, ?string $origin, ?string $expectedTargetOrigin, string $expectedError) use ($permittedUser, $authorizeUrl): void {
    $user = $permittedUser();

    actingAs($user)
        ->get($authorizeUrl($makeAdvisor(), $origin))
        ->assertForbidden()
        ->assertViewHas('targetOrigin', $expectedTargetOrigin)
        ->assertViewHas('accessToken', null)
        ->assertViewHas('error', $expectedError)
        ->assertCookieMissing(EmployeeAdvisorRefreshTokenCookie::NAME);

    expect($user->tokens()->count())->toBe(0);
})->with([
    'origin missing' => [
        fn (): AiAssistant => AiAssistant::factory()->embedEnabled()->create(),
        null,
        null,
        'This website is not authorized to embed this advisor.',
    ],
    'origin not authorized' => [
        fn (): AiAssistant => AiAssistant::factory()->embedEnabled()->create(),
        'https://elsewhere.example.com',
        null,
        'This website is not authorized to embed this advisor.',
    ],
    'origin not http or https' => [
        fn (): AiAssistant => AiAssistant::factory()->embedEnabled()->create(),
        'javascript://intranet.example.edu',
        null,
        'This website is not authorized to embed this advisor.',
    ],
    'origin not https' => [
        fn (): AiAssistant => AiAssistant::factory()->embedEnabled()->create(),
        'http://intranet.example.edu',
        null,
        'This website is not authorized to embed this advisor.',
    ],
    'embed disabled' => [
        fn (): AiAssistant => AiAssistant::factory()->embedEnabled()->create(['is_embed_enabled' => false]),
        'https://intranet.example.edu',
        'https://intranet.example.edu',
        'Embedding is not enabled for this advisor.',
    ],
    'default advisor' => [
        fn (): AiAssistant => AiAssistant::factory()->embedEnabled()->create(['is_default' => true]),
        'https://intranet.example.edu',
        'https://intranet.example.edu',
        'Embedding is not enabled for this advisor.',
    ],
    'archived advisor' => [
        fn (): AiAssistant => AiAssistant::factory()->embedEnabled()->create(['archived_at' => now()]),
        'https://intranet.example.edu',
        'https://intranet.example.edu',
        'Embedding is not enabled for this advisor.',
    ],
]);

it('does not issue tokens to a user who cannot use the advisor', function () use ($authorizeUrl): void {
    $user = user(permissions: ['assistant.view-any', 'assistant.*.view']);
    $advisor = AiAssistant::factory()->embedEnabled()->create();

    actingAs($user)
        ->get($authorizeUrl($advisor))
        ->assertForbidden()
        ->assertViewHas('targetOrigin', 'https://intranet.example.edu')
        ->assertViewHas('accessToken', null)
        ->assertViewHas('error', 'You do not have access to this advisor.');

    expect($user->tokens()->count())->toBe(0);
});

it('is not found when the `EmployeeAdvisorEmbedFeature` flag is inactive', function () use ($permittedUser, $authorizeUrl): void {
    EmployeeAdvisorEmbedFeature::deactivate();

    actingAs($permittedUser())
        ->get($authorizeUrl(AiAssistant::factory()->embedEnabled()->create()))
        ->assertNotFound();
});
