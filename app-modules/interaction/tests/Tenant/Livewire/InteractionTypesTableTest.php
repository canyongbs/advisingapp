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
use AdvisingApp\Interaction\Filament\Resources\InteractionTypes\InteractionTypeResource;
use AdvisingApp\Interaction\Livewire\InteractionTypesTable;
use AdvisingApp\Interaction\Models\Interaction;
use AdvisingApp\Interaction\Models\InteractionType;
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
    $settings->is_type_enabled = true;
    $settings->is_type_required = true;
    $settings->save();
});

it('is forbidden without the settings view permission', function (): void {
    $user = User::factory()->licensed(LicenseType::cases())->create();

    actingAs($user);

    Livewire::test(InteractionTypesTable::class)
        ->assertForbidden();

    $user->givePermissionTo('settings.view-any');

    Livewire::test(InteractionTypesTable::class)
        ->assertSuccessful();
});

it('lists the types and filters them by interactable type', function (): void {
    asSuperAdmin();

    $studentTypes = InteractionType::factory()->count(3)->create(['interactable_type' => InteractableType::Student]);
    $prospectTypes = InteractionType::factory()->count(3)->create(['interactable_type' => InteractableType::Prospect]);

    Livewire::test(InteractionTypesTable::class)
        ->assertCanSeeTableRecords($studentTypes->merge($prospectTypes))
        ->filterTable('interactable_type', InteractableType::Student->value)
        ->assertCanSeeTableRecords($studentTypes)
        ->assertCanNotSeeTableRecords($prospectTypes)
        ->filterTable('interactable_type', InteractableType::Prospect->value)
        ->assertCanSeeTableRecords($prospectTypes)
        ->assertCanNotSeeTableRecords($studentTypes);
});

it('hides the table when types are disabled', function (): void {
    asSuperAdmin();

    InteractionType::factory()->create();

    $settings = app(InteractionManagementSettings::class);
    $settings->is_type_enabled = false;
    $settings->save();

    $component = Livewire::test(InteractionTypesTable::class);

    expect($component->viewData('isEnabled'))->toBeFalse();
});

it('shows the table when types are enabled', function (): void {
    asSuperAdmin();

    expect(Livewire::test(InteractionTypesTable::class)->viewData('isEnabled'))->toBeTrue();
});

describe('view-only user', function (): void {
    beforeEach(function (): void {
        $user = User::factory()->licensed(LicenseType::cases())->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);
    });

    it('does not link the row to the edit page', function (): void {
        $type = InteractionType::factory()->create();

        $component = Livewire::test(InteractionTypesTable::class)->instance();
        assert($component instanceof InteractionTypesTable);

        expect($component->getTable()->getRecordUrl($type))->toBeNull();
    });

    it('cannot create or edit types', function (): void {
        $type = InteractionType::factory()->create();

        Livewire::test(InteractionTypesTable::class)
            ->assertActionHidden(TestAction::make('create')->table())
            ->assertActionHidden(TestAction::make('edit')->table($type));
    });

    it('cannot delete types in bulk', function (): void {
        Livewire::test(InteractionTypesTable::class)
            ->assertTableBulkActionHidden(DeleteBulkAction::class);
    });

    it('cannot change the settings', function (): void {
        Livewire::test(InteractionTypesTable::class)
            ->set('data.is_type_enabled', false)
            ->assertForbidden();

        expect(app(InteractionManagementSettings::class)->is_type_enabled)->toBeTrue();
    });
});

describe('user who can create and update', function (): void {
    beforeEach(function (): void {
        $user = User::factory()->licensed(LicenseType::cases())->create();
        $user->givePermissionTo(['settings.view-any', 'settings.create', 'settings.*.update']);

        actingAs($user);
    });

    it('links the row to the edit page', function (): void {
        $type = InteractionType::factory()->create();

        $component = Livewire::test(InteractionTypesTable::class)->instance();
        assert($component instanceof InteractionTypesTable);

        expect($component->getTable()->getRecordUrl($type))
            ->toBe(InteractionTypeResource::getUrl('edit', ['record' => $type]));
    });

    it('links the create and edit actions to the resource pages', function (): void {
        $type = InteractionType::factory()->create();

        Livewire::test(InteractionTypesTable::class)
            ->assertActionVisible(TestAction::make('create')->table())
            ->assertActionHasUrl(TestAction::make('create')->table(), InteractionTypeResource::getUrl('create'))
            ->assertActionVisible(TestAction::make('edit')->table($type))
            ->assertActionHasUrl(TestAction::make('edit')->table($type), InteractionTypeResource::getUrl('edit', ['record' => $type]));
    });

    it('can change the settings', function (): void {
        Livewire::test(InteractionTypesTable::class)
            ->assertSchemaStateSet([
                'is_type_enabled' => true,
                'is_type_required' => true,
            ], 'form')
            ->set('data.is_type_required', false);

        $settings = app(InteractionManagementSettings::class);

        expect($settings->is_type_required)->toBeFalse()
            ->and($settings->is_type_enabled)->toBeTrue();
    });
});

describe('user who can delete', function (): void {
    beforeEach(function (): void {
        $user = User::factory()->licensed(LicenseType::cases())->create();
        $user->givePermissionTo(['settings.view-any', 'settings.*.delete']);

        actingAs($user);
    });

    it('can see the delete bulk action', function (): void {
        Livewire::test(InteractionTypesTable::class)
            ->assertTableBulkActionVisible(DeleteBulkAction::class);
    });

    it('deletes the selected types', function (): void {
        $types = InteractionType::factory()->count(2)->create();

        Livewire::test(InteractionTypesTable::class)
            ->callTableBulkAction(DeleteBulkAction::class, $types);

        foreach ($types as $type) {
            assertSoftDeleted($type);
        }
    });

    it('skips types that are used by an interaction', function (): void {
        $usedType = InteractionType::factory()->create();
        $unusedType = InteractionType::factory()->create();

        Interaction::factory()->for($usedType, 'type')->create();

        Livewire::test(InteractionTypesTable::class)
            ->callTableBulkAction(DeleteBulkAction::class, [$usedType, $unusedType]);

        assertSoftDeleted($unusedType);
        assertNotSoftDeleted($usedType);
    });
});
