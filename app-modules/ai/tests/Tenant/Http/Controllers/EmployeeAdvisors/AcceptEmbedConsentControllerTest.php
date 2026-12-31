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
use AdvisingApp\Ai\Models\AiThreadFolder;
use AdvisingApp\Authorization\Enums\LicenseType;
use AdvisingApp\Consent\Models\ConsentAgreement;
use App\Models\User;
use Dom\HTMLDocument;
use Filament\Facades\Filament;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\followingRedirects;

$unconsentedUser = fn (): User => user(
    licenses: LicenseType::ConversationalAi,
    permissions: ['assistant.view-any', 'assistant.*.view'],
);

$consentUrl = fn (AiAssistant $advisor): string => route('ai.employee-advisors.embed.consent', ['advisor' => $advisor]);

$authorizeUrl = fn (AiAssistant $advisor, string $origin = 'https://intranet.example.edu'): string => route(
    'ai.employee-advisors.embed.authorize',
    ['advisor' => $advisor, 'origin' => $origin],
);

it('records consent, creates the default chat folders and returns to the authorize page', function () use ($unconsentedUser, $consentUrl, $authorizeUrl): void {
    $user = $unconsentedUser();
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $consentAgreement = ConsentAgreement::factory()->azureOpenAi()->create();

    expect($user->hasConsentedTo($consentAgreement))->toBeFalse()
        ->and($user->aiThreadFolders()->count())->toBe(0);

    actingAs($user)
        ->post($consentUrl($advisor), ['origin' => 'https://intranet.example.edu', 'agreement_hash' => $consentAgreement->contentHash(), 'is_agreed' => '1'])
        ->assertRedirect($authorizeUrl($advisor));

    expect($user->hasConsentedTo($consentAgreement))->toBeTrue()
        ->and($user->aiThreadFolders()->pluck('name')->all())->toEqualCanonicalizing(AiThreadFolder::defaults());
});

it('issues a sign-in code once the user has accepted', function () use ($unconsentedUser, $consentUrl): void {
    $user = $unconsentedUser();
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $consentAgreement = ConsentAgreement::factory()->azureOpenAi()->create();

    expect($user->tokens()->count())->toBe(0);

    actingAs($user);

    followingRedirects()
        ->post($consentUrl($advisor), ['origin' => 'https://intranet.example.edu', 'agreement_hash' => $consentAgreement->contentHash(), 'is_agreed' => '1'])
        ->assertSuccessful()
        ->assertViewIs('ai::employee-advisor-embed-authorization')
        ->assertViewHas('targetOrigin', 'https://intranet.example.edu');

    expect($user->tokens()->count())->toBe(1);
});

it('does not record consent unless the user agrees', function (array $data) use ($unconsentedUser, $consentUrl, $authorizeUrl): void {
    $user = $unconsentedUser();
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $consentAgreement = ConsentAgreement::factory()->azureOpenAi()->create();

    actingAs($user)
        ->from($authorizeUrl($advisor))
        ->post($consentUrl($advisor), ['origin' => 'https://intranet.example.edu', 'agreement_hash' => $consentAgreement->contentHash(), ...$data])
        ->assertRedirect($authorizeUrl($advisor))
        ->assertSessionHasErrors(['is_agreed' => 'You must agree to the terms and conditions to continue.']);

    expect($user->hasConsentedTo($consentAgreement))->toBeFalse();
})->with([
    'is_agreed missing' => [[]],
    'is_agreed false' => [['is_agreed' => '0']],
]);

it('shows the agreement again instead of recording consent when it was edited after the user opened it', function (string $attribute) use ($unconsentedUser, $consentUrl, $authorizeUrl): void {
    $user = $unconsentedUser();
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $consentAgreement = ConsentAgreement::factory()->azureOpenAi()->create();
    $shownHash = $consentAgreement->contentHash();

    $consentAgreement->update([$attribute => 'These are the new terms.']);

    actingAs($user)
        ->post($consentUrl($advisor), ['origin' => 'https://intranet.example.edu', 'agreement_hash' => $shownHash, 'is_agreed' => '1'])
        ->assertRedirect($authorizeUrl($advisor))
        ->assertSessionHasErrors(['is_agreed' => 'This agreement has changed since you opened it. Review it again to continue.']);

    expect($user->hasConsentedTo($consentAgreement))->toBeFalse()
        ->and($user->aiThreadFolders()->count())->toBe(0);

    $response = actingAs($user)
        ->get($authorizeUrl($advisor))
        ->assertSuccessful()
        ->assertViewIs('ai::employee-advisor-embed-consent');

    $form = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR)->querySelector('main form');

    expect($form?->querySelector('input[name="agreement_hash"]')?->getAttribute('value'))->toBe($consentAgreement->contentHash())
        ->and($form?->querySelector('p')?->textContent)->toBe('This agreement has changed since you opened it. Review it again to continue.');
})->with(['title', 'description', 'body']);

it('does not record consent when the advisor cannot be used from the embedding page', function (Closure $makeUser, array $advisorAttributes, string $origin) use ($consentUrl, $authorizeUrl): void {
    $user = $makeUser();
    $advisor = AiAssistant::factory()->embedEnabled()->create($advisorAttributes);
    $consentAgreement = ConsentAgreement::factory()->azureOpenAi()->create();

    actingAs($user)
        ->post($consentUrl($advisor), ['origin' => $origin, 'agreement_hash' => $consentAgreement->contentHash(), 'is_agreed' => '1'])
        ->assertRedirect($authorizeUrl($advisor, $origin));

    expect($user->hasConsentedTo($consentAgreement))->toBeFalse();
})->with([
    'origin not authorized' => [$unconsentedUser, [], 'https://elsewhere.example.com'],
    'embed disabled' => [$unconsentedUser, ['is_embed_enabled' => false], 'https://intranet.example.edu'],
    'user without access' => [fn (): User => user(permissions: ['assistant.view-any', 'assistant.*.view']), [], 'https://intranet.example.edu'],
]);

it('sends a guest to the login page and returns them to the agreement afterwards', function () use ($consentUrl, $authorizeUrl): void {
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $consentAgreement = ConsentAgreement::factory()->azureOpenAi()->create();

    followingRedirects()
        ->post($consentUrl($advisor), ['origin' => 'https://intranet.example.edu', 'agreement_hash' => $consentAgreement->contentHash(), 'is_agreed' => '1'])
        ->assertSuccessful();

    expect(url()->current())->toBe(Filament::getLoginUrl())
        ->and(session('url.intended'))->toBe($authorizeUrl($advisor));
});
