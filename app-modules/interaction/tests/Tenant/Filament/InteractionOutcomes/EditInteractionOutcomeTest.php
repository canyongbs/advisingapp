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
use AdvisingApp\Interaction\Enums\InteractionManagementTab;
use AdvisingApp\Interaction\Filament\Pages\InteractionManagement;
use AdvisingApp\Interaction\Filament\Resources\InteractionOutcomes\InteractionOutcomeResource;
use AdvisingApp\Interaction\Filament\Resources\InteractionOutcomes\Pages\EditInteractionOutcome;
use AdvisingApp\Interaction\Models\Interaction;
use AdvisingApp\Interaction\Models\InteractionOutcome;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertSoftDeleted;
use function Tests\asSuperAdmin;

test('EditInteractionOutcome is gated with proper access control', function (): void {
    $user = User::factory()->licensed(LicenseType::cases())->create();

    $outcome = InteractionOutcome::factory()->create();

    actingAs($user)
        ->get(
            InteractionOutcomeResource::getUrl('edit', ['record' => $outcome])
        )->assertForbidden();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    actingAs($user)
        ->get(
            InteractionOutcomeResource::getUrl('edit', ['record' => $outcome])
        )->assertSuccessful();
});

test('it cannot delete instances used by an interaction', function (): void {
    asSuperAdmin();

    $outcome = InteractionOutcome::factory()->create();

    Interaction::factory()->for($outcome, 'outcome')->create();

    Livewire::test(EditInteractionOutcome::class, ['record' => $outcome->id])
        ->assertActionHidden('delete');
});

test('it cannot update the name to one that only differs by case from another of the same type', function (): void {
    asSuperAdmin();

    InteractionOutcome::factory()->create(['name' => 'Phone', 'interactable_type' => InteractableType::Student]);
    $interactionOutcome = InteractionOutcome::factory()->create(['name' => 'Email', 'interactable_type' => InteractableType::Student]);

    Livewire::test(EditInteractionOutcome::class, ['record' => $interactionOutcome->getKey()])
        ->fillForm(['name' => 'PHONE'])
        ->call('save')
        ->assertHasFormErrors(['name' => 'unique']);

    expect($interactionOutcome->refresh()->name)->toBe('Email');
});

test('it can update the name to one used by a soft-deleted record of the same type', function (): void {
    asSuperAdmin();

    $deletedInteractionOutcome = InteractionOutcome::factory()->create(['name' => 'Phone', 'interactable_type' => InteractableType::Student]);
    $deletedInteractionOutcome->delete();
    $interactionOutcome = InteractionOutcome::factory()->create(['name' => 'Email', 'interactable_type' => InteractableType::Student]);

    Livewire::test(EditInteractionOutcome::class, ['record' => $interactionOutcome->getKey()])
        ->fillForm(['name' => 'Phone'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($interactionOutcome->refresh()->name)->toBe('Phone');
});

test('it can change only the casing of its own name', function (): void {
    asSuperAdmin();

    $interactionOutcome = InteractionOutcome::factory()->create(['name' => 'Phone', 'interactable_type' => InteractableType::Student]);

    Livewire::test(EditInteractionOutcome::class, ['record' => $interactionOutcome->getKey()])
        ->fillForm(['name' => 'PHONE'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($interactionOutcome->refresh()->name)->toBe('PHONE');
});

test('it redirects back to the outcomes tab after deleting', function (): void {
    asSuperAdmin();

    $interactionOutcome = InteractionOutcome::factory()->create();

    Livewire::test(EditInteractionOutcome::class, ['record' => $interactionOutcome->getKey()])
        ->callAction('delete')
        ->assertRedirect(InteractionManagement::getUrl(['tab' => InteractionManagementTab::Outcomes->value]));

    assertSoftDeleted($interactionOutcome);
});
