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
use AdvisingApp\Interaction\Filament\Resources\InteractionStatuses\InteractionStatusResource;
use AdvisingApp\Interaction\Livewire\InteractionStatusesTable;
use AdvisingApp\Interaction\Models\Interaction;
use AdvisingApp\Interaction\Models\InteractionStatus;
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
    $settings->is_status_enabled = true;
    $settings->is_status_required = true;
    $settings->save();
});

it('is forbidden without the settings view permission', function (): void {
    $user = User::factory()->licensed(LicenseType::cases())->create();

    actingAs($user);

    Livewire::test(InteractionStatusesTable::class)
        ->assertForbidden();

    $user->givePermissionTo('settings.view-any');

    Livewire::test(InteractionStatusesTable::class)
        ->assertSuccessful();
});

it('lists the statuses and filters them by interactable type', function (): void {
    asSuperAdmin();

    $studentStatuses = InteractionStatus::factory()->count(3)->create(['interactable_type' => InteractableType::Student]);
    $prospectStatuses = InteractionStatus::factory()->count(3)->create(['interactable_type' => InteractableType::Prospect]);

    Livewire::test(InteractionStatusesTable::class)
        ->assertCanSeeTableRecords($studentStatuses->merge($prospectStatuses))
        ->filterTable('interactable_type', InteractableType::Student->value)
        ->assertCanSeeTableRecords($studentStatuses)
        ->assertCanNotSeeTableRecords($prospectStatuses)
        ->filterTable('interactable_type', InteractableType::Prospect->value)
        ->assertCanSeeTableRecords($prospectStatuses)
        ->assertCanNotSeeTableRecords($studentStatuses);
});

it('hides the table when statuses are disabled', function (): void {
    asSuperAdmin();

    InteractionStatus::factory()->create();

    $settings = app(InteractionManagementSettings::class);
    $settings->is_status_enabled = false;
    $settings->save();

    $component = Livewire::test(InteractionStatusesTable::class);

    expect($component->viewData('isEnabled'))->toBeFalse();
});

it('shows the table when statuses are enabled', function (): void {
    asSuperAdmin();

    expect(Livewire::test(InteractionStatusesTable::class)->viewData('isEnabled'))->toBeTrue();
});

describe('view-only user', function (): void {
    beforeEach(function (): void {
        $user = User::factory()->licensed(LicenseType::cases())->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user);
    });

    it('does not link the row to the edit page', function (): void {
        $status = InteractionStatus::factory()->create();

        $component = Livewire::test(InteractionStatusesTable::class)->instance();
        assert($component instanceof InteractionStatusesTable);

        expect($component->getTable()->getRecordUrl($status))->toBeNull();
    });

    it('cannot create or edit statuses', function (): void {
        $status = InteractionStatus::factory()->create();

        Livewire::test(InteractionStatusesTable::class)
            ->assertActionHidden(TestAction::make('create')->table())
            ->assertActionHidden(TestAction::make('edit')->table($status));
    });

    it('cannot delete statuses in bulk', function (): void {
        Livewire::test(InteractionStatusesTable::class)
            ->assertTableBulkActionHidden(DeleteBulkAction::class);
    });

    it('cannot change the settings', function (): void {
        Livewire::test(InteractionStatusesTable::class)
            ->set('data.is_status_enabled', false)
            ->assertForbidden();

        expect(app(InteractionManagementSettings::class)->is_status_enabled)->toBeTrue();
    });
});

describe('user who can create and update', function (): void {
    beforeEach(function (): void {
        $user = User::factory()->licensed(LicenseType::cases())->create();
        $user->givePermissionTo(['settings.view-any', 'settings.create', 'settings.*.update']);

        actingAs($user);
    });

    it('links the row to the edit page', function (): void {
        $status = InteractionStatus::factory()->create();

        $component = Livewire::test(InteractionStatusesTable::class)->instance();
        assert($component instanceof InteractionStatusesTable);

        expect($component->getTable()->getRecordUrl($status))
            ->toBe(InteractionStatusResource::getUrl('edit', ['record' => $status]));
    });

    it('links the create and edit actions to the resource pages', function (): void {
        $status = InteractionStatus::factory()->create();

        Livewire::test(InteractionStatusesTable::class)
            ->assertActionVisible(TestAction::make('create')->table())
            ->assertActionHasUrl(TestAction::make('create')->table(), InteractionStatusResource::getUrl('create'))
            ->assertActionVisible(TestAction::make('edit')->table($status))
            ->assertActionHasUrl(TestAction::make('edit')->table($status), InteractionStatusResource::getUrl('edit', ['record' => $status]));
    });

    it('can change the settings', function (): void {
        Livewire::test(InteractionStatusesTable::class)
            ->assertSchemaStateSet([
                'is_status_enabled' => true,
                'is_status_required' => true,
            ], 'form')
            ->set('data.is_status_required', false);

        $settings = app(InteractionManagementSettings::class);

        expect($settings->is_status_required)->toBeFalse()
            ->and($settings->is_status_enabled)->toBeTrue();
    });
});

describe('user who can delete', function (): void {
    beforeEach(function (): void {
        $user = User::factory()->licensed(LicenseType::cases())->create();
        $user->givePermissionTo(['settings.view-any', 'settings.*.delete']);

        actingAs($user);
    });

    it('can see the delete bulk action', function (): void {
        Livewire::test(InteractionStatusesTable::class)
            ->assertTableBulkActionVisible(DeleteBulkAction::class);
    });

    it('deletes the selected statuses', function (): void {
        $statuses = InteractionStatus::factory()->count(2)->create();

        Livewire::test(InteractionStatusesTable::class)
            ->callTableBulkAction(DeleteBulkAction::class, $statuses);

        foreach ($statuses as $status) {
            assertSoftDeleted($status);
        }
    });

    it('skips statuses that are used by an interaction', function (): void {
        $usedStatus = InteractionStatus::factory()->create();
        $unusedStatus = InteractionStatus::factory()->create();

        Interaction::factory()->for($usedStatus, 'status')->create();

        Livewire::test(InteractionStatusesTable::class)
            ->callTableBulkAction(DeleteBulkAction::class, [$usedStatus, $unusedStatus]);

        assertSoftDeleted($unusedStatus);
        assertNotSoftDeleted($usedStatus);
    });
});
