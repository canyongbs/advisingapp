<?php

use AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\OrganizationIndustryResource;
use AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\Pages\ListOrganizationIndustries;
use AdvisingApp\Organization\Models\OrganizationIndustry;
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

it('can list organization industries that are not soft deleted', function (): void {
    asSuperAdmin();

    $organizationIndustries = OrganizationIndustry::factory()->count(2)->create();
    $deletedOrganizationIndustry = OrganizationIndustry::factory()->create(['deleted_at' => now()]);

    Livewire::test(ListOrganizationIndustries::class)
        ->assertCanSeeTableRecords($organizationIndustries)
        ->assertCanNotSeeTableRecords([$deletedOrganizationIndustry]);
});

it('can search organization industries by name', function (): void {
    asSuperAdmin();

    $matchingOrganizationIndustry = OrganizationIndustry::factory()->create(['name' => 'Technology']);
    $otherOrganizationIndustry = OrganizationIndustry::factory()->create(['name' => 'Healthcare']);

    Livewire::test(ListOrganizationIndustries::class)
        ->searchTable('Technology')
        ->assertCanSeeTableRecords([$matchingOrganizationIndustry])
        ->assertCanNotSeeTableRecords([$otherOrganizationIndustry]);
});

it('can bulk delete organization industries', function (): void {
    asSuperAdmin();

    $organizationIndustries = OrganizationIndustry::factory()->count(2)->create();

    Livewire::test(ListOrganizationIndustries::class)
        ->selectTableRecords($organizationIndustries)
        ->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk());

    expect(OrganizationIndustry::query()->count())->toBe(0);
});

it('denies access to the list page without the `settings.view-any` permission', function (): void {
    actingAs(User::factory()->licensed(Prospect::getLicenseType())->create())
        ->get(OrganizationIndustryResource::getUrl('index'))
        ->assertForbidden();
});

it('allows access to the list page with the `settings.view-any` permission', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user)
        ->get(OrganizationIndustryResource::getUrl('index'))
        ->assertSuccessful();
});

it('denies access to the list page without the Recruitment CRM license', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user)
        ->get(OrganizationIndustryResource::getUrl('index'))
        ->assertForbidden();
});

it('denies access to the list page when organization support is disabled', function (): void {
    asSuperAdmin();

    setOrganizationSupportEnabled(false);

    get(OrganizationIndustryResource::getUrl('index'))
        ->assertForbidden();
});

it('hides the `New` action without the `settings.create` permission', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    Livewire::test(ListOrganizationIndustries::class)
        ->assertActionHidden(CreateAction::class);
});

it('hides the bulk delete action without the `settings.*.delete` permission', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    Livewire::test(ListOrganizationIndustries::class)
        ->assertActionHidden(TestAction::make(DeleteBulkAction::class)->table()->bulk());
});
