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

use AdvisingApp\Ai\Actions\IssueEmployeeAdvisorSignInCode;
use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Ai\Support\EmployeeAdvisorRefreshTokenCookie;
use AdvisingApp\Ai\Support\EmployeeAdvisorTokenAbility;
use AdvisingApp\Authorization\Enums\LicenseType;
use AdvisingApp\Authorization\Enums\TokenAbility;
use AdvisingApp\Consent\Models\ConsentAgreement;
use App\Models\User;
use Dom\HTMLDocument;
use Filament\Facades\Filament;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Tests\withAiConsent;

$permittedUser = fn (): User => withAiConsent(user(
    licenses: LicenseType::ConversationalAi,
    permissions: ['assistant.view-any', 'assistant.*.view'],
));

$authorizeUrl = fn (AiAssistant $advisor, ?string $origin = 'https://intranet.example.edu'): string => route(
    'ai.employee-advisors.embed.authorize',
    ['advisor' => $advisor, 'origin' => $origin],
);

it('issues a sign-in code and sends it to the embedding page', function () use ($permittedUser, $authorizeUrl): void {
    $user = $permittedUser();
    $advisor = AiAssistant::factory()->embedEnabled()->create();

    expect($user->tokens()->count())->toBe(0);

    $response = actingAs($user)
        ->get($authorizeUrl($advisor, 'https://intranet.example.edu:8443/staff/home?tab=1'))
        ->assertSuccessful()
        ->assertViewHas('targetOrigin', 'https://intranet.example.edu:8443')
        ->assertViewHas('error')
        ->assertCookieMissing(EmployeeAdvisorRefreshTokenCookie::NAME);

    $signInCode = PersonalAccessToken::findToken($response->viewData('signInCode'));

    expect($signInCode?->tokenable?->is($user))->toBeTrue()
        ->and($signInCode->name)->toBe(IssueEmployeeAdvisorSignInCode::NAME)
        ->and($signInCode->can(TokenAbility::IssueEmployeeAdvisorAccessToken->value))->toBeTrue()
        ->and($signInCode->can(EmployeeAdvisorTokenAbility::forAdvisor($advisor)))->toBeTrue()
        ->and($signInCode->can(TokenAbility::AccessEmployeeAdvisorApi->value))->toBeFalse()
        ->and($signInCode->expires_at->lessThanOrEqualTo(now()->addMinute()))->toBeTrue()
        ->and($user->tokens()->count())->toBe(1);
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
        ->assertViewHas('signInCode')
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
        ->assertViewHas('signInCode')
        ->assertViewHas('error', 'You do not have access to this advisor.');

    expect($user->tokens()->count())->toBe(0);
});

it('shows the AI consent agreement instead of issuing a sign-in code to a user who has not accepted it', function () use ($authorizeUrl): void {
    $user = user(licenses: LicenseType::ConversationalAi, permissions: ['assistant.view-any', 'assistant.*.view']);
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $consentAgreement = ConsentAgreement::factory()->azureOpenAi()->create([
        'description' => 'Please **review** this policy.',
        'body' => 'Use it *responsibly*.<script>alert("unsafe")</script>',
    ]);

    $response = actingAs($user)
        ->get($authorizeUrl($advisor, 'https://intranet.example.edu:8443/staff/home?tab=1'))
        ->assertSuccessful()
        ->assertViewIs('ai::employee-advisor-embed-consent');

    $main = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR)->querySelector('main');

    expect(trim((string) $main?->querySelector('h1')?->textContent))->toBe($consentAgreement->title)
        ->and($main?->querySelector('.prose strong')?->textContent)->toBe('review')
        ->and($main?->querySelector('.fi-section .prose em')?->textContent)->toBe('responsibly')
        ->and($main?->querySelector('script'))->toBeNull()
        ->and($main?->querySelector('form')?->getAttribute('action'))->toBe(route('ai.employee-advisors.embed.consent', ['advisor' => $advisor]))
        ->and($main?->querySelector('input[name="origin"]')?->getAttribute('value'))->toBe('https://intranet.example.edu:8443')
        ->and($main?->querySelector('input[name="agreement_hash"]')?->getAttribute('value'))->toBe($consentAgreement->contentHash())
        ->and($main?->querySelector('input[name="is_agreed"]')?->hasAttribute('required'))->toBeTrue()
        ->and($main?->querySelector('form a')?->getAttribute('href'))->toBe(route('ai.employee-advisors.embed.authorize', [
            'advisor' => $advisor,
            'origin' => 'https://intranet.example.edu:8443',
            'has_declined' => true,
        ]))
        ->and($user->tokens()->count())->toBe(0)
        ->and($user->hasConsentedTo($consentAgreement))->toBeFalse();
});

it('does not issue a sign-in code or record consent when the user declines the AI consent agreement', function (): void {
    $user = user(licenses: LicenseType::ConversationalAi, permissions: ['assistant.view-any', 'assistant.*.view']);
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $consentAgreement = ConsentAgreement::factory()->azureOpenAi()->create();

    actingAs($user)
        ->get(route('ai.employee-advisors.embed.authorize', [
            'advisor' => $advisor,
            'origin' => 'https://intranet.example.edu',
            'has_declined' => true,
        ]))
        ->assertForbidden()
        ->assertViewHas('targetOrigin', 'https://intranet.example.edu')
        ->assertViewHas('signInCode', null)
        ->assertViewHas('error', 'You must accept the AI usage agreement to chat with this advisor. Sign in again to review it.');

    expect($user->tokens()->count())->toBe(0)
        ->and($user->hasConsentedTo($consentAgreement))->toBeFalse();
});

it('asks the user to accept the AI consent agreement again once it has been edited', function () use ($permittedUser, $authorizeUrl): void {
    $user = $permittedUser();
    $advisor = AiAssistant::factory()->embedEnabled()->create();

    actingAs($user)
        ->get($authorizeUrl($advisor))
        ->assertViewIs('ai::employee-advisor-embed-authorization');

    ConsentAgreement::query()->sole()->update(['body' => 'These are the new terms.']);

    actingAs($user)
        ->get($authorizeUrl($advisor))
        ->assertSuccessful()
        ->assertViewIs('ai::employee-advisor-embed-consent')
        ->assertViewHas('consentAgreement', fn (ConsentAgreement $consentAgreement): bool => $consentAgreement->body === 'These are the new terms.');
});

it('does not show the AI consent agreement to a user who cannot use the advisor', function () use ($authorizeUrl): void {
    ConsentAgreement::factory()->azureOpenAi()->create();

    actingAs(user(permissions: ['assistant.view-any', 'assistant.*.view']))
        ->get($authorizeUrl(AiAssistant::factory()->embedEnabled()->create()))
        ->assertForbidden()
        ->assertViewHas('error', 'You do not have access to this advisor.');
});
