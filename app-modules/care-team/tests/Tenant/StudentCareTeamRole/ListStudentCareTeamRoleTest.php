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

use AdvisingApp\CareTeam\Filament\Resources\ProspectCareTeamRoles\ProspectCareTeamRoleResource;
use AdvisingApp\CareTeam\Filament\Resources\StudentCareTeamRoles\Pages\ListStudentCareTeamRoles;
use AdvisingApp\CareTeam\Filament\Resources\StudentCareTeamRoles\StudentCareTeamRoleResource;
use AdvisingApp\CareTeam\Models\CareTeamRole;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Enums\CareTeamRoleType;
use App\Models\User;
use Filament\Actions\DeleteBulkAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Tests\asSuperAdmin;
use function Tests\setStudentManagementEnabled;

test('ListStudentCareTeamRole is gated with proper access control', function (): void {
    $user = User::factory()->licensed(Student::getLicenseType())->create();

    actingAs($user)
        ->get(
            StudentCareTeamRoleResource::getUrl('index')
        )->assertForbidden();

    $user->givePermissionTo('settings.view-any');

    actingAs($user)
        ->get(
            StudentCareTeamRoleResource::getUrl('index')
        )->assertSuccessful();
});

test('The correct details are displayed on the ListStudentCareTeamRole page', function (): void {
    $careTeamRoles = CareTeamRole::factory()->count(3)->create(['type' => CareTeamRoleType::Student]);

    asSuperAdmin();

    $component = Livewire::test(ListStudentCareTeamRoles::class)
        ->set('tableRecordsPerPage', 3);

    $component
        ->assertSuccessful()
        ->assertCanSeeTableRecords($careTeamRoles)
        ->assertCountTableRecords(3);

    $careTeamRoles->each(
        fn (CareTeamRole $careTeamRole) => $component
            ->assertTableColumnStateSet(
                'id',
                $careTeamRole->id,
                $careTeamRole
            )
            ->assertTableColumnStateSet(
                'name',
                $careTeamRole->name,
                $careTeamRole
            )
            ->assertTableColumnStateSet(
                'is_default',
                $careTeamRole->is_default,
                $careTeamRole
            )
    );
});

test('the delete bulk action is gated by the delete permission', function (): void {
    $user = User::factory()->licensed(Student::getLicenseType())->create();

    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    Livewire::test(ListStudentCareTeamRoles::class)
        ->assertOk()
        ->assertTableBulkActionHidden(DeleteBulkAction::class);

    $user->givePermissionTo('settings.*.delete');

    Livewire::test(ListStudentCareTeamRoles::class)
        ->assertOk()
        ->assertTableBulkActionVisible(DeleteBulkAction::class);
});

it('is forbidden while Student Management is disabled but prospect roles stay reachable', function (): void {
    $user = User::factory()->licensed([Student::getLicenseType(), Prospect::getLicenseType()])->create();
    $user->givePermissionTo('settings.view-any');

    setStudentManagementEnabled(false);

    actingAs($user)
        ->get(StudentCareTeamRoleResource::getUrl('index'))
        ->assertForbidden();

    actingAs($user)
        ->get(ProspectCareTeamRoleResource::getUrl('index'))
        ->assertSuccessful();
});
