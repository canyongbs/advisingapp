<?php

use AdvisingApp\Organization\Filament\Resources\OrganizationTypes\OrganizationTypeResource;
use AdvisingApp\Organization\Filament\Resources\OrganizationTypes\Pages\EditOrganizationType;
use AdvisingApp\Organization\Models\OrganizationType;
use AdvisingApp\Prospect\Models\Prospect;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Tests\asSuperAdmin;

it('can update an organization type', function (): void {
    asSuperAdmin();

    $organizationType = OrganizationType::factory()->create(['name' => 'Vendor']);

    Livewire::test(EditOrganizationType::class, ['record' => $organizationType->getRouteKey()])
        ->fillForm(['name' => 'Supplier', 'is_default' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    $organizationType->refresh();

    expect($organizationType->name)->toBe('Supplier')
        ->and($organizationType->is_default)->toBeTrue();
});

it('can keep its own name', function (): void {
    asSuperAdmin();

    $organizationType = OrganizationType::factory()->create(['name' => 'Vendor']);

    Livewire::test(EditOrganizationType::class, ['record' => $organizationType->getRouteKey()])
        ->fillForm(['name' => 'vendor'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($organizationType->refresh()->name)->toBe('vendor');
});

it('rejects a name matching another organization type case-insensitively', function (): void {
    asSuperAdmin();

    OrganizationType::factory()->create(['name' => 'Vendor']);
    $organizationType = OrganizationType::factory()->create(['name' => 'Partner']);

    Livewire::test(EditOrganizationType::class, ['record' => $organizationType->getRouteKey()])
        ->fillForm(['name' => 'vendor'])
        ->call('save')
        ->assertHasFormErrors(['name' => 'unique']);

    expect($organizationType->refresh()->name)->toBe('Partner');
});

it('can delete an organization type', function (): void {
    asSuperAdmin();

    $organizationType = OrganizationType::factory()->create();

    Livewire::test(EditOrganizationType::class, ['record' => $organizationType->getRouteKey()])
        ->callAction(DeleteAction::class)
        ->assertRedirect(OrganizationTypeResource::getUrl('index'));

    expect($organizationType->refresh()->trashed())->toBeTrue();
});

it('denies access to the edit page without the `settings.*.update` permission', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo(['settings.view-any', 'settings.*.view']);

    $organizationType = OrganizationType::factory()->create();

    actingAs($user)
        ->get(OrganizationTypeResource::getUrl('edit', ['record' => $organizationType]))
        ->assertForbidden();
});

it('hides the `Delete` action without the `settings.*.delete` permission', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo(['settings.view-any', 'settings.*.view', 'settings.*.update']);

    actingAs($user);

    $organizationType = OrganizationType::factory()->create();

    Livewire::test(EditOrganizationType::class, ['record' => $organizationType->getRouteKey()])
        ->assertActionHidden(DeleteAction::class);
});
