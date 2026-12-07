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
use AdvisingApp\Interaction\Filament\Resources\InteractionRelations\InteractionRelationResource;
use AdvisingApp\Interaction\Livewire\InteractionRelationsTable;
use AdvisingApp\Interaction\Models\Interaction;
use AdvisingApp\Interaction\Models\InteractionRelation;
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
    $settings->is_relation_enabled = true;
    $settings->is_relation_required = true;
    $settings->save();
});

it('is forbidden without the settings view permission', function (): void {
    $user = User::factory()->licensed(LicenseType::cases())->create();

    actingAs($user);

    Livewire::test(InteractionRelationsTable::class)
        ->assertForbidden();

    $user->givePermissionTo('settings.view-any');

    Livewire::test(InteractionRelationsTable::class)
        ->assertSuccessful();
});

it('lists the relations and filters them by interactable type', function (): void {
    asSuperAdmin();

    $studentRelations = InteractionRelation::factory()->count(3)->create(['interactable_type' => InteractableType::Student]);
    $prospectRelations = InteractionRelation::factory()->count(3)->create(['interactable_type' => InteractableType::Prospect]);

    Livewire::test(InteractionRelationsTable::class)
        ->assertCanSeeTableRecords($studentRelations->merge($prospectRelations))
        ->filterTable('interactable_type', InteractableType::Student->value)
        ->assertCanSeeTableRecords($studentRelations)
        ->assertCanNotSeeTableRecords($prospectRelations)
        ->filterTable('interactable_type', InteractableType::Prospect->value)
        ->assertCanSeeTableRecords($prospectRelations)
        ->assertCanNotSeeTableRecords($studentRelations);
});

it('hides the table when relations are disabled', function (): void {
    asSuperAdmin();

    InteractionRelation::factory()->create();

    $settings = app(InteractionManagementSettings::class);
    $settings->is_relation_enabled = false;
    $settings->save();

    $component = Livewire::test(InteractionRelationsTable::class);

    expect($component->viewData('isEnabled'))->toBeFalse();
});

it('shows the table when relations are enabled', function (): void {
    asSuperAdmin();

    expect(Livewire::test(InteractionRelationsTable::class)->viewData('isEnabled'))->toBeTrue();
});

describe('view-only user', function (): void {
    beforeEach(function (): void {
        $user = User::factory()->licensed(LicenseType::cases())->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);
    });

    it('does not link the row to the edit page', function (): void {
        $relation = InteractionRelation::factory()->create();

        $component = Livewire::test(InteractionRelationsTable::class)->instance();
        assert($component instanceof InteractionRelationsTable);

        expect($component->getTable()->getRecordUrl($relation))->toBeNull();
    });

    it('cannot create or edit relations', function (): void {
        $relation = InteractionRelation::factory()->create();

        Livewire::test(InteractionRelationsTable::class)
            ->assertActionHidden(TestAction::make('create')->table())
            ->assertActionHidden(TestAction::make('edit')->table($relation));
    });

    it('cannot delete relations in bulk', function (): void {
        Livewire::test(InteractionRelationsTable::class)
            ->assertTableBulkActionHidden(DeleteBulkAction::class);
    });

    it('cannot change the settings', function (): void {
        Livewire::test(InteractionRelationsTable::class)
            ->set('data.is_relation_enabled', false)
            ->assertForbidden();

        expect(app(InteractionManagementSettings::class)->is_relation_enabled)->toBeTrue();
    });
});

describe('user who can create and update', function (): void {
    beforeEach(function (): void {
        $user = User::factory()->licensed(LicenseType::cases())->create();
        $user->givePermissionTo(['settings.view-any', 'settings.create', 'settings.*.update']);

        actingAs($user);
    });

    it('links the row to the edit page', function (): void {
        $relation = InteractionRelation::factory()->create();

        $component = Livewire::test(InteractionRelationsTable::class)->instance();
        assert($component instanceof InteractionRelationsTable);

        expect($component->getTable()->getRecordUrl($relation))
            ->toBe(InteractionRelationResource::getUrl('edit', ['record' => $relation]));
    });

    it('links the create and edit actions to the resource pages', function (): void {
        $relation = InteractionRelation::factory()->create();

        Livewire::test(InteractionRelationsTable::class)
            ->assertActionVisible(TestAction::make('create')->table())
            ->assertActionHasUrl(TestAction::make('create')->table(), InteractionRelationResource::getUrl('create'))
            ->assertActionVisible(TestAction::make('edit')->table($relation))
            ->assertActionHasUrl(TestAction::make('edit')->table($relation), InteractionRelationResource::getUrl('edit', ['record' => $relation]));
    });

    it('can change the settings', function (): void {
        Livewire::test(InteractionRelationsTable::class)
            ->assertSchemaStateSet([
                'is_relation_enabled' => true,
                'is_relation_required' => true,
            ], 'form')
            ->set('data.is_relation_required', false);

        $settings = app(InteractionManagementSettings::class);

        expect($settings->is_relation_required)->toBeFalse()
            ->and($settings->is_relation_enabled)->toBeTrue();
    });
});

describe('user who can delete', function (): void {
    beforeEach(function (): void {
        $user = User::factory()->licensed(LicenseType::cases())->create();
        $user->givePermissionTo(['settings.view-any', 'settings.*.delete']);

        actingAs($user);
    });

    it('can see the delete bulk action', function (): void {
        Livewire::test(InteractionRelationsTable::class)
            ->assertTableBulkActionVisible(DeleteBulkAction::class);
    });

    it('deletes the selected relations', function (): void {
        $relations = InteractionRelation::factory()->count(2)->create();

        Livewire::test(InteractionRelationsTable::class)
            ->callTableBulkAction(DeleteBulkAction::class, $relations);

        foreach ($relations as $relation) {
            assertSoftDeleted($relation);
        }
    });

    it('skips relations that are used by an interaction', function (): void {
        $usedRelation = InteractionRelation::factory()->create();
        $unusedRelation = InteractionRelation::factory()->create();

        Interaction::factory()->for($usedRelation, 'relation')->create();

        Livewire::test(InteractionRelationsTable::class)
            ->callTableBulkAction(DeleteBulkAction::class, [$usedRelation, $unusedRelation]);

        assertSoftDeleted($unusedRelation);
        assertNotSoftDeleted($usedRelation);
    });
});
