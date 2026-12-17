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
use AdvisingApp\Authorization\Models\UserGroup;
use AdvisingApp\Interaction\Filament\Resources\Interactions\InteractionResource;
use AdvisingApp\Interaction\Filament\Resources\Interactions\Pages\CreateInteraction;
use AdvisingApp\Interaction\Models\Interaction;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Filament\Forms\Components\UserSelect;
use App\Models\Authenticatable;
use App\Models\User;
use Filament\Forms\Components\MorphToSelect;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Tests\asSuperAdmin;
use function Tests\setProspectManagementEnabled;

it('only offers students as an interaction relation while Prospect Management is disabled', function (): void {
    asSuperAdmin();

    $relationTypes = function (): array {
        $component = Livewire::test(CreateInteraction::class)->assertSuccessful()->instance();

        $select = collect($component->getSchema('form')->getFlatComponents(withHidden: true))
            ->first(fn (mixed $candidate): bool => $candidate instanceof MorphToSelect);

        assert($select instanceof MorphToSelect);

        return array_keys($select->getTypes());
    };

    expect($relationTypes())->toContain((new Prospect())->getMorphClass(), (new Student())->getMorphClass());

    setProspectManagementEnabled(false);

    expect($relationTypes())
        ->toContain((new Student())->getMorphClass())
        ->not->toContain((new Prospect())->getMorphClass());
});

test('CreateInteraction is gated with proper access control', function (): void {
    $user = User::factory()->licensed(LicenseType::cases())->create();

    actingAs($user)
        ->get(
            InteractionResource::getUrl('create')
        )->assertForbidden();

    $user->givePermissionTo('interaction.view-any');
    $user->givePermissionTo('interaction.create');

    actingAs($user)
        ->get(
            InteractionResource::getUrl('create')
        )->assertSuccessful();
});

it('interaction_confidential_users UserSelect does not show admin users in options by default on CreateInteraction', function (): void {
    $user = User::factory()->licensed(LicenseType::cases())->create();
    $user->givePermissionTo('interaction.view-any');
    $user->givePermissionTo('interaction.create');

    actingAs($user);

    $regularUser = User::factory()->create();
    $adminUser = User::factory()->create();
    $adminUser->assignRole(Authenticatable::SUPER_ADMIN_ROLE);

    Livewire::test(CreateInteraction::class)
        ->assertSuccessful()
        ->assertFormFieldExists('interaction_confidential_users', checkFieldUsing: function (UserSelect $field) use ($regularUser, $adminUser): bool {
            return ! empty($field->getSearchResults($regularUser->name))
                && empty($field->getSearchResults($adminUser->name));
        });
});

it('interaction_confidential_users UserSelect shows all users when filter_admins_from_selection config is false on CreateInteraction', function (): void {
    Config::set('app.filter_admins_from_selection', false);

    $user = User::factory()->licensed(LicenseType::cases())->create();
    $user->givePermissionTo('interaction.view-any');
    $user->givePermissionTo('interaction.create');

    actingAs($user);

    $adminUser = User::factory()->create();
    $adminUser->assignRole(Authenticatable::SUPER_ADMIN_ROLE);

    Livewire::test(CreateInteraction::class)
        ->assertSuccessful()
        ->assertFormFieldExists('interaction_confidential_users', checkFieldUsing: function (UserSelect $field) use ($adminUser): bool {
            return ! empty($field->getSearchResults($adminUser->name));
        });
});

it('interaction_confidential_user_groups select does not show archived groups on CreateInteraction', function (): void {
    $user = User::factory()->licensed(LicenseType::cases())->create();
    $user->givePermissionTo('interaction.view-any');
    $user->givePermissionTo('interaction.create');

    actingAs($user);

    $activeUserGroup = UserGroup::factory()->create();
    $archivedUserGroup = UserGroup::factory()->archived()->create();

    Livewire::test(CreateInteraction::class)
        ->assertSuccessful()
        ->assertFormFieldExists('interaction_confidential_user_groups', checkFieldUsing: function (Select $field) use ($activeUserGroup, $archivedUserGroup): bool {
            return ! empty($field->getSearchResults($activeUserGroup->name))
                && empty($field->getSearchResults($archivedUserGroup->name));
        });
});

it('does not offer archived students in the related to select', function (): void {
    asSuperAdmin();

    $student = Student::factory()->create();

    $archived = Student::factory()->create();
    $archived->archive();

    Livewire::test(CreateInteraction::class)
        ->assertSuccessful()
        ->fillForm(['interactable_type' => $student->getMorphClass()])
        ->assertFormFieldExists('interactable_id', checkFieldUsing: function (Select $field) use ($student, $archived): bool {
            $sisids = array_map(strval(...), array_keys($field->getSearchResults('')));

            expect($sisids)->toContain($student->getKey())
                ->and($sisids)->not->toContain($archived->getKey());

            return true;
        });
});

it('accepts an active student as the submitted related record', function (): void {
    asSuperAdmin();

    $student = Student::factory()->create();

    Livewire::test(CreateInteraction::class)
        ->fillForm([
            'interactable_type' => $student->getMorphClass(),
            'interactable_id' => $student->getKey(),
        ])
        ->call('create')
        ->assertHasNoFormErrors(['interactable_id']);
});

it('does not create an interaction for an archived student even when their id is submitted', function (): void {
    asSuperAdmin();

    $archived = Student::factory()->create();
    $archived->archive();

    Livewire::test(CreateInteraction::class)
        ->fillForm([
            'interactable_type' => $archived->getMorphClass(),
            'interactable_id' => $archived->getKey(),
        ])
        ->call('create')
        ->assertHasFormErrors(['interactable_id']);

    expect(Interaction::query()->count())->toBe(0);
});
