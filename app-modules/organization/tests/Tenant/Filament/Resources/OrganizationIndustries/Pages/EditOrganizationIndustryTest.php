<?php

use AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\OrganizationIndustryResource;
use AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\Pages\EditOrganizationIndustry;
use AdvisingApp\Organization\Models\OrganizationIndustry;
use AdvisingApp\Prospect\Models\Prospect;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Tests\asSuperAdmin;

it('can update an organization industry', function (): void {
    asSuperAdmin();

    $organizationIndustry = OrganizationIndustry::factory()->create(['name' => 'Technology']);

    Livewire::test(EditOrganizationIndustry::class, ['record' => $organizationIndustry->getRouteKey()])
        ->fillForm(['name' => 'Software', 'is_default' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    $organizationIndustry->refresh();

    expect($organizationIndustry->name)->toBe('Software')
        ->and($organizationIndustry->is_default)->toBeTrue();
});

it('can keep its own name', function (): void {
    asSuperAdmin();

    $organizationIndustry = OrganizationIndustry::factory()->create(['name' => 'Technology']);

    Livewire::test(EditOrganizationIndustry::class, ['record' => $organizationIndustry->getRouteKey()])
        ->fillForm(['name' => 'technology'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($organizationIndustry->refresh()->name)->toBe('technology');
});

it('rejects a name matching another organization industry case-insensitively', function (): void {
    asSuperAdmin();

    OrganizationIndustry::factory()->create(['name' => 'Technology']);
    $organizationIndustry = OrganizationIndustry::factory()->create(['name' => 'Healthcare']);

    Livewire::test(EditOrganizationIndustry::class, ['record' => $organizationIndustry->getRouteKey()])
        ->fillForm(['name' => 'technology'])
        ->call('save')
        ->assertHasFormErrors(['name' => 'unique']);

    expect($organizationIndustry->refresh()->name)->toBe('Healthcare');
});

it('can delete an organization industry', function (): void {
    asSuperAdmin();

    $organizationIndustry = OrganizationIndustry::factory()->create();

    Livewire::test(EditOrganizationIndustry::class, ['record' => $organizationIndustry->getRouteKey()])
        ->callAction(DeleteAction::class)
        ->assertRedirect(OrganizationIndustryResource::getUrl('index'));

    expect($organizationIndustry->refresh()->trashed())->toBeTrue();
});

it('denies access to the edit page without the `settings.*.update` permission', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo(['settings.view-any', 'settings.*.view']);

    $organizationIndustry = OrganizationIndustry::factory()->create();

    actingAs($user)
        ->get(OrganizationIndustryResource::getUrl('edit', ['record' => $organizationIndustry]))
        ->assertForbidden();
});

it('hides the `Delete` action without the `settings.*.delete` permission', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo(['settings.view-any', 'settings.*.view', 'settings.*.update']);

    actingAs($user);

    $organizationIndustry = OrganizationIndustry::factory()->create();

    Livewire::test(EditOrganizationIndustry::class, ['record' => $organizationIndustry->getRouteKey()])
        ->assertActionHidden(DeleteAction::class);
});
