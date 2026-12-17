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
use AdvisingApp\Authorization\Models\Role;
use AdvisingApp\Authorization\Models\UserGroup;
use AdvisingApp\Team\Models\Department;
use App\Filament\Resources\Users\Actions\AssignLicensesBulkAction;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Authenticatable;
use App\Models\User;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Filters\SelectFilter;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function PHPUnit\Framework\assertFalse;
use function PHPUnit\Framework\assertTrue;

use STS\FilamentImpersonate\Actions\Impersonate;
use STS\FilamentImpersonate\Facades\Impersonation;

use function Tests\asSuperAdmin;
use function Tests\setEnterpriseAiEnabled;
use function Tests\setProspectManagementEnabled;
use function Tests\setStudentManagementEnabled;

it('renders impersonate button for non super admin users when user is super admin', function (): void {
    asSuperAdmin();

    $user = User::factory()->create();

    $component = Livewire::test(ListUsers::class);

    $component
        ->assertSuccessful()
        ->assertCountTableRecords(2)
        ->assertTableActionVisible(Impersonate::class, $user);
});

it('does not render impersonate button for super admin users when user is not super admin', function (): void {
    $superAdmin = User::factory()->create();
    asSuperAdmin($superAdmin);

    $user = User::factory()
        ->create()
        ->givePermissionTo('user.view-any', 'user.*.view');
    actingAs($user);

    $component = Livewire::test(ListUsers::class);

    $component
        ->assertSuccessful()
        ->assertCountTableRecords(1)
        ->assertCanSeeTableRecords([$user])
        ->assertCanNotSeeTableRecords([$superAdmin]);
});

it('does not render impersonate button for super admin users at all', function (): void {
    $superAdmin = User::factory()->create();
    asSuperAdmin($superAdmin);

    $user = User::factory()->create();
    asSuperAdmin($user);

    $component = Livewire::test(ListUsers::class);

    $component
        ->assertSuccessful()
        ->assertCountTableRecords(2)
        ->assertTableActionHidden(Impersonate::class, $superAdmin);
});

it('does not render impersonate button for super admin users even if user is also a Super Admin', function (): void {
    $superAdmin = User::factory()->create();
    asSuperAdmin($superAdmin);

    $user = User::factory()
        ->create();

    $user->assignRole(Authenticatable::SUPER_ADMIN_ROLE);

    actingAs($user);

    $component = Livewire::test(ListUsers::class);

    $component
        ->assertSuccessful()
        ->assertCountTableRecords(2)
        ->assertTableActionHidden(Impersonate::class, $superAdmin);
});

it('allows super admin user to impersonate', function (): void {
    $superAdmin = User::factory()->create();
    asSuperAdmin($superAdmin);

    $user = User::factory()->create();

    $component = Livewire::test(ListUsers::class);

    $component
        ->assertSuccessful()
        ->assertCountTableRecords(2)
        ->callTableAction(Impersonate::class, $user);

    expect(Impersonation::isImpersonating())->toBeTrue()
        ->and(auth()->id())->toBe($user->id);
});

it('allows a user to leave impersonate', function (): void {
    $first = User::factory()->create();
    asSuperAdmin($first);

    $second = User::factory()->create();

    Impersonation::enter($first, $second);

    expect(Impersonation::isImpersonating())->toBeTrue()
        ->and(auth()->id())->toBe($second->id);

    Impersonation::leave();

    expect(Impersonation::isImpersonating())->toBeFalse()
        ->and(auth()->id())->toBe($first->id);
});

it('hides the bulk delete action from a user without the delete permission', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('user.view-any');
    actingAs($user);

    User::factory(2)->create();

    Livewire::test(ListUsers::class)
        ->assertSuccessful()
        ->assertTableBulkActionHidden(DeleteBulkAction::class);
});

it('shows the bulk delete action to a user with the delete permission', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('user.view-any', 'user.*.delete');
    actingAs($user);

    User::factory(2)->create();

    Livewire::test(ListUsers::class)
        ->assertSuccessful()
        ->assertTableBulkActionVisible(DeleteBulkAction::class);
});

it('hides the bulk restore action from a user without the restore permission', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('user.view-any');
    actingAs($user);

    User::factory(2)->create()->each(fn (User $record) => $record->delete());

    Livewire::test(ListUsers::class)
        ->assertSuccessful()
        ->assertTableBulkActionHidden(RestoreBulkAction::class);
});

it('shows the bulk restore action to a user with the restore permission', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('user.view-any', 'user.*.restore');
    actingAs($user);

    User::factory(2)->create()->each(fn (User $record) => $record->delete());

    Livewire::test(ListUsers::class)
        ->assertSuccessful()
        ->filterTable('trashed', '0')
        ->assertTableBulkActionVisible(RestoreBulkAction::class);
});

it('does not allow a user without permission to assign licenses in bulk', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo([
        'user.view-any',
        'user.create',
        'user.*.update',
        'user.*.view',
        'user.*.delete',
        'user.*.restore',
        'user.*.force-delete',
    ]);
    actingAs($user);

    $records = User::factory(2)->create()->prepend($user);

    Livewire::test(ListUsers::class)
        ->assertSuccessful()
        ->assertCountTableRecords($records->count())
        ->assertTableBulkActionHidden(AssignLicensesBulkAction::class);
});

it('allows a user with permission to assign licenses in bulk', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo([
        'user.view-any',
        'user.create',
        'user.*.update',
        'user.*.view',
        'user.*.delete',
        'user.*.restore',
        'user.*.force-delete',
        'license.view-any',
        'license.create',
        'license.*.update',
        'license.*.view',
        'license.*.delete',
        'license.*.restore',
        'license.*.force-delete',
    ]);
    actingAs($user);

    $records = User::factory(2)->create()->prepend($user);

    $licenseTypes = collect(LicenseType::cases());

    $records->each(function (User $record) use ($licenseTypes): void {
        $licenseTypes->each(fn (\AdvisingApp\Authorization\Enums\LicenseType|string|array|null $license) => assertFalse($record->hasLicense($license)));
    });

    Livewire::test(ListUsers::class)
        ->assertSuccessful()
        ->assertCountTableRecords($records->count())
        ->callTableBulkAction(AssignLicensesBulkAction::class, $records, [
            'replace' => true,
            ...$licenseTypes->mapWithKeys(fn (LicenseType $licenseType): array => [$licenseType->value => true]),
        ])
        ->assertHasNoTableBulkActionErrors()
        ->assertNotified('Assigned Licenses');

    $records->each(function (User $record) use ($licenseTypes): void {
        $record->refresh();
        $licenseTypes->each(fn (LicenseType $licenseType) => assertTrue($record->hasLicense($licenseType)));
    });
});

it('can filter users by multiple departments', function (): void {
    asSuperAdmin();

    $adminDepartment = Department::factory()->create();

    $adminDepartmentGroup = User::factory()
        ->count(3)
        ->create();

    $adminDepartmentGroup->each(function (User $user) use ($adminDepartment): void {
        $user->department()->associate($adminDepartment)->save();
    });

    $modDepartment = Department::factory()->create();

    $modsDepartmentGroup = User::factory()
        ->count(3)
        ->create();

    $modsDepartmentGroup->each(function (User $user) use ($modDepartment): void {
        $user->department()->associate($modDepartment)->save();
    });

    $supportDepartment = Department::factory()->create();

    $supportDepartmentGroup = User::factory()
        ->count(3)
        ->create();

    $supportDepartmentGroup->each(function (User $user) use ($supportDepartment): void {
        $user->department()->associate($supportDepartment)->save();
    });

    Livewire::test(ListUsers::class)
        ->set('tableRecordsPerPage', 10)
        ->assertCanSeeTableRecords($adminDepartmentGroup->merge($modsDepartmentGroup)->merge($supportDepartmentGroup))
        ->filterTable('department', [$adminDepartment->id, $modDepartment->id])
        ->assertCanSeeTableRecords(
            $adminDepartmentGroup
        )
        ->assertCanNotSeeTableRecords($supportDepartmentGroup);
});

it('it filters users based on department', function (): void {
    asSuperAdmin();

    $departmentA = Department::factory()->create(['name' => 'Department A']);
    $departmentB = Department::factory()->create(['name' => 'Department B']);

    $userInDepartmentA = User::factory()
        ->count(3)
        ->create();

    $userInDepartmentA->each(function (User $user) use ($departmentA): void {
        $user->department()->associate($departmentA)->save();
    });

    $userInDepartmentB = User::factory()
        ->count(3)
        ->create();

    $userInDepartmentB->each(function (User $user) use ($departmentB): void {
        $user->department()->associate($departmentB)->save();
    });

    $unassignedUser = User::factory()->count(2)->create();

    Livewire::test(ListUsers::class)
        ->set('tableRecordsPerPage', 10)
        ->assertCanSeeTableRecords($unassignedUser->merge($userInDepartmentA)->merge($userInDepartmentB))
        ->filterTable('department', [$departmentA->getKey()])
        ->assertCanSeeTableRecords(
            $userInDepartmentA
        )
        ->assertCanNotSeeTableRecords(
            $unassignedUser->merge($userInDepartmentB)
        )
        ->filterTable('department', [$departmentB->getKey()])
        ->assertCanSeeTableRecords(
            $userInDepartmentB
        )
        ->assertCanNotSeeTableRecords(
            $unassignedUser->merge($userInDepartmentA)
        )
        ->filterTable('department', ['unassigned'])
        ->assertCanSeeTableRecords(
            $unassignedUser
        )
        ->assertCanNotSeeTableRecords(
            $userInDepartmentA->merge($userInDepartmentB)
        );
});

it('filters users based on roles', function (): void {
    asSuperAdmin();

    $roleA = Role::factory()->create(['name' => 'Role A']);
    $roleB = Role::factory()->create(['name' => 'Role B']);
    $roleC = Role::factory()->create(['name' => 'Role C']);

    $usersInRoleA = User::factory()
        ->count(3)
        ->create()
        ->each(function (User $user) use ($roleA): void {
            $user->assignRole($roleA);
        });

    $usersInRoleB = User::factory()
        ->count(3)
        ->create()
        ->each(function (User $user) use ($roleB): void {
            $user->assignRole($roleB);
        });

    $usersInRoleC = User::factory()
        ->count(3)
        ->create()
        ->each(function (User $user) use ($roleC): void {
            $user->assignRole($roleC);
        });

    $noRolesUsers = User::factory()->count(2)->create();

    Livewire::test(ListUsers::class)
        ->set('tableRecordsPerPage', 10)
        ->filterTable('roles', [$roleA->getKey()])
        ->assertCanSeeTableRecords(
            $usersInRoleA
        )
        ->assertCanNotSeeTableRecords(
            $noRolesUsers->merge($usersInRoleB)->merge($usersInRoleC)
        )
        ->filterTable('roles', [$roleB->getKey()])
        ->assertCanSeeTableRecords(
            $usersInRoleB
        )
        ->assertCanNotSeeTableRecords(
            $noRolesUsers->merge($usersInRoleA)->merge($usersInRoleC)
        )
        ->filterTable('roles', [$roleB->getKey(), $roleC->getKey()])
        ->assertCanSeeTableRecords(
            $usersInRoleB->merge($usersInRoleC)
        )
        ->assertCanNotSeeTableRecords(
            $noRolesUsers->merge($usersInRoleA)
        )
        ->filterTable('roles', ['none'])
        ->assertCanSeeTableRecords(
            $noRolesUsers
        )
        ->assertCanNotSeeTableRecords(
            $usersInRoleA->merge($usersInRoleB)->merge($usersInRoleC)
        );
});

it('filters users based on roles inherited through their groups', function (): void {
    asSuperAdmin();

    $role = Role::factory()->create();

    $userWithRoleThroughGroup = User::factory()->create();

    $userGroup = UserGroup::factory()->create();
    $userGroup->assignRole($role);
    $userGroup->users()->attach($userWithRoleThroughGroup);

    $userInGroupWithAdminRole = User::factory()->create();

    $adminRoleUserGroup = UserGroup::factory()->create();
    $adminRoleUserGroup->roles()->attach(Role::query()->superAdmin()->firstOrFail());
    $adminRoleUserGroup->users()->attach($userInGroupWithAdminRole);

    $userInDeletedGroup = User::factory()->create();

    $deletedUserGroup = UserGroup::factory()->create();
    $deletedUserGroup->assignRole($role);
    $deletedUserGroup->users()->attach($userInDeletedGroup);
    $deletedUserGroup->delete();

    $userWithoutRoles = User::factory()->create();

    $userWithOtherRole = User::factory()->create();
    $userWithOtherRole->assignRole(Role::factory()->create());

    Livewire::test(ListUsers::class)
        ->filterTable('roles', [$role->getKey()])
        ->assertCanSeeTableRecords([$userWithRoleThroughGroup])
        ->assertCanNotSeeTableRecords([$userInGroupWithAdminRole, $userInDeletedGroup, $userWithoutRoles, $userWithOtherRole])
        ->filterTable('roles', ['none'])
        ->assertCanSeeTableRecords([$userInGroupWithAdminRole, $userInDeletedGroup, $userWithoutRoles])
        ->assertCanNotSeeTableRecords([$userWithRoleThroughGroup, $userWithOtherRole])
        ->filterTable('roles', ['none', $role->getKey()])
        ->assertCanSeeTableRecords([$userWithRoleThroughGroup, $userInGroupWithAdminRole, $userInDeletedGroup, $userWithoutRoles])
        ->assertCanNotSeeTableRecords([$userWithOtherRole]);
});

it('Filter users based on licenses', function (): void {
    asSuperAdmin();

    $usersWithRetentionCrmLicense = User::factory()
        ->count(3)
        ->create()
        ->each(function (User $user): void {
            $user->grantLicense(LicenseType::RetentionCrm);
        });

    $usersWithRecruitmentCrmLicense = User::factory()
        ->count(3)
        ->create()
        ->each(function (User $user): void {
            $user->grantLicense(LicenseType::RecruitmentCrm);
        });

    $usersWithConversationalAiLicense = User::factory()
        ->count(3)
        ->create()
        ->each(function (User $user): void {
            $user->grantLicense(LicenseType::ConversationalAi);
        });
    $usersWithoutLicense = User::factory()
        ->count(3)
        ->create();

    Livewire::test(ListUsers::class)
        ->filterTable('licenses', [LicenseType::RetentionCrm->value])
        ->assertCanSeeTableRecords($usersWithRetentionCrmLicense)
        ->assertCanNotSeeTableRecords($usersWithRecruitmentCrmLicense->merge($usersWithConversationalAiLicense)->merge($usersWithoutLicense))
        ->filterTable('licenses', [LicenseType::RecruitmentCrm->value])
        ->assertCanSeeTableRecords($usersWithRecruitmentCrmLicense)
        ->assertCanNotSeeTableRecords($usersWithRetentionCrmLicense->merge($usersWithConversationalAiLicense)->merge($usersWithoutLicense))
        ->filterTable('licenses', [LicenseType::ConversationalAi->value])
        ->assertCanSeeTableRecords($usersWithConversationalAiLicense)
        ->assertCanNotSeeTableRecords($usersWithRetentionCrmLicense->merge($usersWithRecruitmentCrmLicense)->merge($usersWithoutLicense))
        ->filterTable('licenses', ['no_assigned_license'])
        ->assertCanSeeTableRecords($usersWithoutLicense)
        ->assertCanNotSeeTableRecords($usersWithRetentionCrmLicense->merge($usersWithRecruitmentCrmLicense)->merge($usersWithConversationalAiLicense));
});

it('Filter users based on Created After', function (): void {
    asSuperAdmin();

    $createdAfterUsers = User::factory()
        ->count(5)
        ->sequence(
            ['created_at' => '2024-11-20 23:00:00'],
            ['created_at' => '2024-11-22 03:00:00'],
            ['created_at' => '2024-11-23 04:00:00'],
            ['created_at' => '2024-11-24 05:30:00'],
            ['created_at' => '2024-11-25 06:00:00'],
        )
        ->create();

    $createdBeforeUsers = User::factory()
        ->count(4)
        ->sequence(
            ['created_at' => '2024-11-20 22:00:00'],
            ['created_at' => '2024-11-18 03:00:00'],
            ['created_at' => '2024-11-17 04:00:00'],
            ['created_at' => '2024-11-16 05:30:00'],
        )
        ->create();

    Livewire::test(ListUsers::class)
        ->set('tableRecordsPerPage', 10)
        ->assertCanSeeTableRecords($createdAfterUsers->merge($createdBeforeUsers))
        ->filterTable('created_after', ['created_at' => '11/20/2024 23:00:00'])
        ->assertCanSeeTableRecords($createdAfterUsers)
        ->assertCanNotSeeTableRecords($createdBeforeUsers);
});

describe('student management', function (): void {
    it('hides the Retention license column while Student Management is disabled', function (): void {
        asSuperAdmin();

        Livewire::test(ListUsers::class)
            ->assertTableColumnVisible(LicenseType::RetentionCrm->value . '_enabled');

        setStudentManagementEnabled(false);

        Livewire::test(ListUsers::class)
            ->assertTableColumnHidden(LicenseType::RetentionCrm->value . '_enabled')
            ->assertTableColumnVisible(LicenseType::RecruitmentCrm->value . '_enabled');
    });
});

describe('prospect management', function (): void {
    it('hides the Recruitment license column while Prospect Management is disabled', function (): void {
        asSuperAdmin();

        Livewire::test(ListUsers::class)
            ->assertTableColumnVisible(LicenseType::RecruitmentCrm->value . '_enabled');

        setProspectManagementEnabled(false);

        Livewire::test(ListUsers::class)
            ->assertTableColumnHidden(LicenseType::RecruitmentCrm->value . '_enabled')
            ->assertTableColumnVisible(LicenseType::RetentionCrm->value . '_enabled');
    });
});

describe('prospect management bulk assignment', function (): void {
    it('does not offer the Recruitment license in the assign licenses bulk action while Prospect Management is disabled', function (): void {
        asSuperAdmin();

        $records = User::factory()->count(2)->create();

        Livewire::test(ListUsers::class)
            ->mountTableBulkAction(AssignLicensesBulkAction::class, $records)
            ->assertSchemaComponentExists(LicenseType::RecruitmentCrm->value, 'mountedActionSchema0');

        setProspectManagementEnabled(false);

        Livewire::test(ListUsers::class)
            ->mountTableBulkAction(AssignLicensesBulkAction::class, $records)
            ->assertSchemaComponentDoesNotExist(LicenseType::RecruitmentCrm->value, 'mountedActionSchema0')
            ->assertSchemaComponentExists(LicenseType::RetentionCrm->value, 'mountedActionSchema0');
    });
});

describe('enterprise ai', function (): void {
    it('hides the `ConversationalAi` license column while Enterprise AI is disabled', function (): void {
        asSuperAdmin();

        Livewire::test(ListUsers::class)
            ->assertTableColumnVisible(LicenseType::ConversationalAi->value . '_enabled');

        setEnterpriseAiEnabled(false);

        Livewire::test(ListUsers::class)
            ->assertTableColumnHidden(LicenseType::ConversationalAi->value . '_enabled')
            ->assertTableColumnVisible(LicenseType::RetentionCrm->value . '_enabled');
    });

    it('excludes the `ConversationalAi` license from the license filter while Enterprise AI is disabled', function (): void {
        asSuperAdmin();

        $licenseFilterOptions = function (): array {
            $licensesFilter = Livewire::test(ListUsers::class)->instance()->getTable()->getFilter('licenses');

            assert($licensesFilter instanceof SelectFilter);

            return $licensesFilter->getOptions()['Licenses'];
        };

        expect($licenseFilterOptions())->toHaveKey(LicenseType::ConversationalAi->value);

        setEnterpriseAiEnabled(false);

        expect($licenseFilterOptions())->not->toHaveKey(LicenseType::ConversationalAi->value)
            ->toHaveKeys([LicenseType::RetentionCrm->value, LicenseType::RecruitmentCrm->value]);
    });

    it('treats users with only a `ConversationalAi` license as having no assigned license while Enterprise AI is disabled', function (): void {
        asSuperAdmin();

        $aiOnlyUser = User::factory()->licensed(LicenseType::ConversationalAi)->create();
        $retentionUser = User::factory()->licensed(LicenseType::RetentionCrm)->create();
        $unlicensedUser = User::factory()->create();

        Livewire::test(ListUsers::class)
            ->filterTable('licenses', ['no_assigned_license'])
            ->assertCanSeeTableRecords([$unlicensedUser])
            ->assertCanNotSeeTableRecords([$aiOnlyUser, $retentionUser]);

        setEnterpriseAiEnabled(false);

        Livewire::test(ListUsers::class)
            ->filterTable('licenses', ['no_assigned_license'])
            ->assertCanSeeTableRecords([$unlicensedUser, $aiOnlyUser])
            ->assertCanNotSeeTableRecords([$retentionUser]);
    });

    it('does not filter by the `ConversationalAi` license while Enterprise AI is disabled', function (): void {
        asSuperAdmin();

        $aiOnlyUser = User::factory()->licensed(LicenseType::ConversationalAi)->create();

        Livewire::test(ListUsers::class)
            ->filterTable('licenses', [LicenseType::ConversationalAi->value])
            ->assertCanSeeTableRecords([$aiOnlyUser]);

        setEnterpriseAiEnabled(false);

        Livewire::test(ListUsers::class)
            ->filterTable('licenses', [LicenseType::ConversationalAi->value])
            ->assertCanNotSeeTableRecords([$aiOnlyUser]);
    });
});
