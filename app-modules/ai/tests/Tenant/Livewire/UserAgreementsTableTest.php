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

use AdvisingApp\Ai\Livewire\UserAgreementsTable;
use AdvisingApp\Authorization\Enums\LicenseType;
use AdvisingApp\Consent\Enums\ConsentAgreementType;
use AdvisingApp\Consent\Models\ConsentAgreement;
use AdvisingApp\Consent\Models\UserConsentAgreement;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Tests\asSuperAdmin;

describe('edit action', function (): void {
    it('allows updating a consent agreement with the same title as the current record', function (): void {
        asSuperAdmin();

        $consentAgreement = ConsentAgreement::factory()->create(['title' => 'AI Usage Agreement']);

        Livewire::test(UserAgreementsTable::class)
            ->callAction(TestAction::make('edit')->table($consentAgreement), data: [
                'title' => 'AI Usage Agreement',
            ])
            ->assertHasNoFormErrors();
    });

    it('does not allow updating a consent agreement with a title longer than 255 characters', function (): void {
        asSuperAdmin();

        $consentAgreement = ConsentAgreement::factory()->create(['title' => 'AI Usage Agreement']);

        Livewire::test(UserAgreementsTable::class)
            ->callAction(TestAction::make('edit')->table($consentAgreement), data: [
                'title' => str_repeat('a', 256),
            ])
            ->assertHasFormErrors(['title' => 'max']);

        expect($consentAgreement->refresh()->title)->toBe('AI Usage Agreement');
    });

    it('does not allow updating a consent agreement to a title matching another consent agreement case-insensitively', function (): void {
        asSuperAdmin();

        ConsentAgreement::factory()->create(['title' => 'AI Usage Agreement']);
        $consentAgreement = ConsentAgreement::factory()->create(['title' => 'Data Privacy Agreement']);

        Livewire::test(UserAgreementsTable::class)
            ->callAction(TestAction::make('edit')->table($consentAgreement), data: [
                'title' => 'ai usage agreement',
            ])
            ->assertHasFormErrors(['title' => 'unique']);

        expect($consentAgreement->refresh()->title)->toBe('Data Privacy Agreement');
    });

    it('allows updating a consent agreement to a title freed up by a soft-deleted consent agreement case-insensitively', function (): void {
        asSuperAdmin();

        $deletedConsentAgreement = ConsentAgreement::factory()->create(['title' => 'AI Usage Agreement']);
        DB::table('consent_agreements')->where('id', $deletedConsentAgreement->getKey())->update(['deleted_at' => now()]);

        $consentAgreement = ConsentAgreement::factory()->create(['title' => 'Data Privacy Agreement']);

        Livewire::test(UserAgreementsTable::class)
            ->callAction(TestAction::make('edit')->table($consentAgreement), data: [
                'title' => 'ai usage agreement',
            ])
            ->assertHasNoFormErrors();

        expect($consentAgreement->refresh()->title)->toBe('ai usage agreement');
    });

    it('warns that saving consent agreement edits resets everyone\'s consents', function (): void {
        asSuperAdmin();

        $consentAgreement = ConsentAgreement::factory()->create([
            'title' => 'AI Usage Agreement',
            'type' => ConsentAgreementType::AzureOpenAI,
        ]);

        Livewire::test(UserAgreementsTable::class)
            ->assertActionExists(TestAction::make('edit')->table($consentAgreement), checkActionUsing: fn (Action $action): bool => str_contains(
                (string) collect($action->getExtraModalFooterActions())
                    ->first(fn (mixed $footerAction): bool => ($footerAction instanceof Action) && ($footerAction->getName() === 'save_changes'))
                    ?->getModalDescription(),
                "reset everyone's consents",
            ));
    });

    it('saves consent agreement edits only after confirming `save_changes` and then resets existing consents', function (): void {
        asSuperAdmin();

        $consentAgreement = ConsentAgreement::factory()->create([
            'title' => 'AI Usage Agreement',
            'description' => 'Original description',
            'body' => 'Original body',
            'type' => ConsentAgreementType::AzureOpenAI,
        ]);

        $consentingUser = user();
        $consentingUser->consentTo($consentAgreement);

        $activeUserConsent = UserConsentAgreement::query()
            ->where('consent_agreement_id', $consentAgreement->getKey())
            ->where('user_id', $consentingUser->getKey())
            ->whereNull('deleted_at')
            ->first();
        assert($activeUserConsent instanceof UserConsentAgreement);

        $updatedData = [
            'title' => 'AI Usage Agreement Updated',
            'description' => 'Updated description',
            'body' => 'Updated body',
        ];

        $component = Livewire::test(UserAgreementsTable::class)
            ->assertActionExists(
                TestAction::make('edit')->table($consentAgreement),
                checkActionUsing: fn (Action $action): bool => $action->getModalSubmitAction() === null,
            )
            ->mountAction(TestAction::make('edit')->table($consentAgreement))
            ->fillForm($updatedData)
            ->mountAction('save_changes');

        $consentAgreement->refresh();

        expect($consentAgreement->title)->toBe('AI Usage Agreement')
            ->and($consentAgreement->description)->toBe('Original description')
            ->and($consentAgreement->body)->toBe('Original body')
            ->and($consentingUser->hasConsentedTo($consentAgreement))->toBeTrue()
            ->and($activeUserConsent->fresh()?->deleted_at)->toBeNull();

        $component->callMountedAction();

        $consentAgreement->refresh();

        expect($consentAgreement->title)->toBe($updatedData['title'])
            ->and($consentAgreement->description)->toBe($updatedData['description'])
            ->and($consentAgreement->body)->toBe($updatedData['body'])
            ->and($consentingUser->hasConsentedTo($consentAgreement))->toBeFalse()
            ->and($activeUserConsent->fresh()?->deleted_at)->not->toBeNull();
    });
});

it('ignores a `page` query parameter left over from another tab on the same page', function (): void {
    asSuperAdmin();

    $consentAgreements = ConsentAgreement::factory()->count(2)->create();

    Livewire::withQueryParams(['page' => 2])
        ->test(UserAgreementsTable::class)
        ->assertCanSeeTableRecords($consentAgreements);
});

describe('authorization', function (): void {
    it('forbids mounting without a conversational ai license', function (): void {
        actingAs(user(
            permissions: ['settings.view-any'],
        ));

        Livewire::test(UserAgreementsTable::class)
            ->assertForbidden();
    });

    it('forbids mounting without the `settings.view-any` permission', function (): void {
        actingAs(user(
            licenses: [LicenseType::ConversationalAi],
        ));

        Livewire::test(UserAgreementsTable::class)
            ->assertForbidden();
    });

    it('hides the edit action for a view-only user', function (): void {
        actingAs(user(
            licenses: [LicenseType::ConversationalAi],
            permissions: ['settings.view-any'],
        ));

        $consentAgreement = ConsentAgreement::factory()->create(['title' => 'AI Usage Agreement']);

        Livewire::test(UserAgreementsTable::class)
            ->assertActionHidden(TestAction::make(EditAction::class)->table($consentAgreement));
    });
});
