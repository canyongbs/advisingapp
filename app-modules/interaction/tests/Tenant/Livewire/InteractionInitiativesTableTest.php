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

use AdvisingApp\Authorization\Enums\LicenseType;
use AdvisingApp\Interaction\Enums\InteractableType;
use AdvisingApp\Interaction\Filament\Resources\InteractionInitiatives\InteractionInitiativeResource;
use AdvisingApp\Interaction\Livewire\InteractionInitiativesTable;
use AdvisingApp\Interaction\Models\Interaction;
use AdvisingApp\Interaction\Models\InteractionInitiative;
use AdvisingApp\Interaction\Settings\InteractionManagementSettings;
use App\Models\User;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertNotSoftDeleted;
use function Pest\Laravel\assertSoftDeleted;
use function Tests\asSuperAdmin;

beforeEach(function (): void {
    $settings = app(InteractionManagementSettings::class);
    $settings->is_initiative_enabled = true;
    $settings->is_initiative_required = true;
    $settings->save();
});

it('is forbidden without the settings view permission', function (): void {
    $user = User::factory()->licensed(LicenseType::cases())->create();

    actingAs($user);

    Livewire::test(InteractionInitiativesTable::class)
        ->assertForbidden();

    $user->givePermissionTo('settings.view-any');

    Livewire::test(InteractionInitiativesTable::class)
        ->assertSuccessful();
});

it('lists the initiatives and filters them by interactable type', function (): void {
    asSuperAdmin();

    $studentInitiatives = InteractionInitiative::factory()->count(3)->create(['interactable_type' => InteractableType::Student]);
    $prospectInitiatives = InteractionInitiative::factory()->count(3)->create(['interactable_type' => InteractableType::Prospect]);

    Livewire::test(InteractionInitiativesTable::class)
        ->assertCanSeeTableRecords($studentInitiatives->merge($prospectInitiatives))
        ->filterTable('interactable_type', InteractableType::Student->value)
        ->assertCanSeeTableRecords($studentInitiatives)
        ->assertCanNotSeeTableRecords($prospectInitiatives)
        ->filterTable('interactable_type', InteractableType::Prospect->value)
        ->assertCanSeeTableRecords($prospectInitiatives)
        ->assertCanNotSeeTableRecords($studentInitiatives);
});

it('hides the table when initiatives are disabled', function (): void {
    asSuperAdmin();

    InteractionInitiative::factory()->create();

    $settings = app(InteractionManagementSettings::class);
    $settings->is_initiative_enabled = false;
    $settings->save();

    $component = Livewire::test(InteractionInitiativesTable::class);

    expect($component->viewData('isEnabled'))->toBeFalse();
});

it('shows the table when initiatives are enabled', function (): void {
    asSuperAdmin();

    expect(Livewire::test(InteractionInitiativesTable::class)->viewData('isEnabled'))->toBeTrue();
});

describe('view-only user', function (): void {
    beforeEach(function (): void {
        $user = User::factory()->licensed(LicenseType::cases())->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);
    });

    it('does not link the row to the edit page', function (): void {
        $initiative = InteractionInitiative::factory()->create();

        $component = Livewire::test(InteractionInitiativesTable::class)->instance();
        assert($component instanceof InteractionInitiativesTable);

        expect($component->getTable()->getRecordUrl($initiative))->toBeNull();
    });

    it('cannot create or edit initiatives', function (): void {
        $initiative = InteractionInitiative::factory()->create();

        Livewire::test(InteractionInitiativesTable::class)
            ->assertActionHidden(TestAction::make('create')->table())
            ->assertActionHidden(TestAction::make('edit')->table($initiative));
    });

    it('cannot delete initiatives in bulk', function (): void {
        Livewire::test(InteractionInitiativesTable::class)
            ->assertTableBulkActionHidden(DeleteBulkAction::class);
    });

    it('cannot change the settings', function (): void {
        Livewire::test(InteractionInitiativesTable::class)
            ->set('data.is_initiative_enabled', false)
            ->assertForbidden();

        expect(app(InteractionManagementSettings::class)->is_initiative_enabled)->toBeTrue();
    });
});

describe('user who can create and update', function (): void {
    beforeEach(function (): void {
        $user = User::factory()->licensed(LicenseType::cases())->create();
        $user->givePermissionTo(['settings.view-any', 'settings.create', 'settings.*.update']);

        actingAs($user);
    });

    it('links the row to the edit page', function (): void {
        $initiative = InteractionInitiative::factory()->create();

        $component = Livewire::test(InteractionInitiativesTable::class)->instance();
        assert($component instanceof InteractionInitiativesTable);

        expect($component->getTable()->getRecordUrl($initiative))
            ->toBe(InteractionInitiativeResource::getUrl('edit', ['record' => $initiative]));
    });

    it('links the create and edit actions to the resource pages', function (): void {
        $initiative = InteractionInitiative::factory()->create();

        Livewire::test(InteractionInitiativesTable::class)
            ->assertActionVisible(TestAction::make('create')->table())
            ->assertActionHasUrl(TestAction::make('create')->table(), InteractionInitiativeResource::getUrl('create'))
            ->assertActionVisible(TestAction::make('edit')->table($initiative))
            ->assertActionHasUrl(TestAction::make('edit')->table($initiative), InteractionInitiativeResource::getUrl('edit', ['record' => $initiative]));
    });

    it('can change the settings', function (): void {
        Livewire::test(InteractionInitiativesTable::class)
            ->assertSchemaStateSet([
                'is_initiative_enabled' => true,
                'is_initiative_required' => true,
            ], 'form')
            ->set('data.is_initiative_required', false);

        $settings = app(InteractionManagementSettings::class);

        expect($settings->is_initiative_required)->toBeFalse()
            ->and($settings->is_initiative_enabled)->toBeTrue();
    });
});

describe('user who can delete', function (): void {
    beforeEach(function (): void {
        $user = User::factory()->licensed(LicenseType::cases())->create();
        $user->givePermissionTo(['settings.view-any', 'settings.*.delete']);

        actingAs($user);
    });

    it('can see the delete bulk action', function (): void {
        Livewire::test(InteractionInitiativesTable::class)
            ->assertTableBulkActionVisible(DeleteBulkAction::class);
    });

    it('deletes the selected initiatives', function (): void {
        $initiatives = InteractionInitiative::factory()->count(2)->create();

        Livewire::test(InteractionInitiativesTable::class)
            ->callTableBulkAction(DeleteBulkAction::class, $initiatives);

        foreach ($initiatives as $initiative) {
            assertSoftDeleted($initiative);
        }
    });

    it('skips initiatives that are used by an interaction', function (): void {
        $usedInitiative = InteractionInitiative::factory()->create();
        $unusedInitiative = InteractionInitiative::factory()->create();

        Interaction::factory()->for($usedInitiative, 'initiative')->create();

        Livewire::test(InteractionInitiativesTable::class)
            ->callTableBulkAction(DeleteBulkAction::class, [$usedInitiative, $unusedInitiative]);

        assertSoftDeleted($unusedInitiative);
        assertNotSoftDeleted($usedInitiative);
    });
});
