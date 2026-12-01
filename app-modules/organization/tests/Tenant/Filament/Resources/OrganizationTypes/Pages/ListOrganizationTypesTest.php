<?php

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
