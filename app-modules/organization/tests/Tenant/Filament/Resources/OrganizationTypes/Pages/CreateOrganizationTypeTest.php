<?php

use AdvisingApp\Organization\Filament\Resources\OrganizationTypes\OrganizationTypeResource;
use AdvisingApp\Organization\Filament\Resources\OrganizationTypes\Pages\CreateOrganizationType;
use AdvisingApp\Organization\Models\OrganizationType;
use AdvisingApp\Prospect\Models\Prospect;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Tests\asSuperAdmin;

it('can create an organization type', function (): void {
    asSuperAdmin();

    Livewire::test(CreateOrganizationType::class)
        ->fillForm(['name' => 'Vendor', 'is_default' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    $organizationType = OrganizationType::query()->sole();

    expect($organizationType->name)->toBe('Vendor')
        ->and($organizationType->is_default)->toBeTrue();
});

it('validates the form', function (array $data, array $errors): void {
    asSuperAdmin();

    Livewire::test(CreateOrganizationType::class)
        ->fillForm($data)
        ->call('create')
        ->assertHasFormErrors($errors);

    expect(OrganizationType::query()->count())->toBe(0);
})->with([
    'name missing' => [['name' => null], ['name' => 'required']],
    'name too long' => [['name' => str_repeat('a', 256)], ['name' => 'max']],
]);

it('rejects a name matching an existing organization type case-insensitively', function (string $name): void {
    asSuperAdmin();

    OrganizationType::factory()->create(['name' => 'Vendor']);

    Livewire::test(CreateOrganizationType::class)
        ->fillForm(['name' => $name])
        ->call('create')
        ->assertHasFormErrors(['name' => 'unique']);

    expect(OrganizationType::query()->count())->toBe(1);
})->with([
    'exact match' => ['Vendor'],
    'case variant' => ['vendor'],
]);

it('allows a name that was freed up by a soft-deleted organization type', function (): void {
    asSuperAdmin();

    OrganizationType::factory()->create(['name' => 'Vendor'])->delete();

    Livewire::test(CreateOrganizationType::class)
        ->fillForm(['name' => 'Vendor'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(OrganizationType::query()->sole()->name)->toBe('Vendor');
});

it('denies access to the create page without the `settings.create` permission', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user)
        ->get(OrganizationTypeResource::getUrl('create'))
        ->assertForbidden();
});
