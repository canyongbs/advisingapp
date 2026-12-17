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

use AdvisingApp\Organization\Filament\Resources\OrganizationTypes\OrganizationTypeResource;
use AdvisingApp\Organization\Filament\Resources\OrganizationTypes\Pages\ListOrganizationTypes;
use AdvisingApp\Organization\Models\OrganizationType;
use AdvisingApp\Prospect\Models\Prospect;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Tests\asSuperAdmin;
use function Tests\setOrganizationSupportEnabled;
use function Tests\setProspectManagementEnabled;

it('can list organization types that are not soft deleted', function (): void {
    asSuperAdmin();

    $organizationTypes = OrganizationType::factory()->count(2)->create();
    $deletedOrganizationType = OrganizationType::factory()->create(['deleted_at' => now()]);

    Livewire::test(ListOrganizationTypes::class)
        ->assertCanSeeTableRecords($organizationTypes)
        ->assertCanNotSeeTableRecords([$deletedOrganizationType]);
});

it('can search organization types by name', function (): void {
    asSuperAdmin();

    $matchingOrganizationType = OrganizationType::factory()->create(['name' => 'Vendor']);
    $otherOrganizationType = OrganizationType::factory()->create(['name' => 'Partner']);

    Livewire::test(ListOrganizationTypes::class)
        ->searchTable('Vendor')
        ->assertCanSeeTableRecords([$matchingOrganizationType])
        ->assertCanNotSeeTableRecords([$otherOrganizationType]);
});

it('can bulk delete organization types', function (): void {
    asSuperAdmin();

    $organizationTypes = OrganizationType::factory()->count(2)->create();

    Livewire::test(ListOrganizationTypes::class)
        ->selectTableRecords($organizationTypes)
        ->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk());

    expect(OrganizationType::query()->count())->toBe(0);
});

it('denies access to the list page without the `settings.view-any` permission', function (): void {
    actingAs(User::factory()->licensed(Prospect::getLicenseType())->create())
        ->get(OrganizationTypeResource::getUrl('index'))
        ->assertForbidden();
});

it('allows access to the list page with the `settings.view-any` permission', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user)
        ->get(OrganizationTypeResource::getUrl('index'))
        ->assertSuccessful();
});

it('denies access to the list page without the Recruitment CRM license', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user)
        ->get(OrganizationTypeResource::getUrl('index'))
        ->assertForbidden();
});

it('denies access to the list page when organization support is disabled', function (): void {
    asSuperAdmin();

    setOrganizationSupportEnabled(false);

    get(OrganizationTypeResource::getUrl('index'))
        ->assertForbidden();
});

it('hides the `New` action without the `settings.create` permission', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    Livewire::test(ListOrganizationTypes::class)
        ->assertActionHidden(CreateAction::class);
});

it('hides the bulk delete action without the `settings.*.delete` permission', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    Livewire::test(ListOrganizationTypes::class)
        ->assertActionHidden(TestAction::make(DeleteBulkAction::class)->table()->bulk());
});

describe('authorization', function (): void {
    it('denies access to the list page while Prospect Management is disabled', function (): void {
        asSuperAdmin();

        get(OrganizationTypeResource::getUrl('index'))->assertSuccessful();

        setProspectManagementEnabled(false);

        get(OrganizationTypeResource::getUrl('index'))->assertForbidden();
    });
});
