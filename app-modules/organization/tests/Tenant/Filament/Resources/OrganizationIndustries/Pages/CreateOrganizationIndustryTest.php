<?php

use AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\OrganizationIndustryResource;
use AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\Pages\CreateOrganizationIndustry;
use AdvisingApp\Organization\Models\OrganizationIndustry;
use AdvisingApp\Prospect\Models\Prospect;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Tests\asSuperAdmin;

it('can create an organization industry', function (): void {
    asSuperAdmin();

    Livewire::test(CreateOrganizationIndustry::class)
        ->fillForm(['name' => 'Technology', 'is_default' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    $organizationIndustry = OrganizationIndustry::query()->sole();

    expect($organizationIndustry->name)->toBe('Technology')
        ->and($organizationIndustry->is_default)->toBeTrue();
});

it('validates the form', function (array $data, array $errors): void {
    asSuperAdmin();

    Livewire::test(CreateOrganizationIndustry::class)
        ->fillForm($data)
        ->call('create')
        ->assertHasFormErrors($errors);

    expect(OrganizationIndustry::query()->count())->toBe(0);
})->with([
    'name missing' => [['name' => null], ['name' => 'required']],
    'name too long' => [['name' => str_repeat('a', 256)], ['name' => 'max']],
]);

it('rejects a name matching an existing organization industry case-insensitively', function (string $name): void {
    asSuperAdmin();

    OrganizationIndustry::factory()->create(['name' => 'Technology']);

    Livewire::test(CreateOrganizationIndustry::class)
        ->fillForm(['name' => $name])
        ->call('create')
        ->assertHasFormErrors(['name' => 'unique']);

    expect(OrganizationIndustry::query()->count())->toBe(1);
})->with([
    'exact match' => ['Technology'],
    'case variant' => ['technology'],
]);

it('allows a name that was freed up by a soft-deleted organization industry', function (): void {
    asSuperAdmin();

    OrganizationIndustry::factory()->create(['name' => 'Technology'])->delete();

    Livewire::test(CreateOrganizationIndustry::class)
        ->fillForm(['name' => 'Technology'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(OrganizationIndustry::query()->sole()->name)->toBe('Technology');
});

it('denies access to the create page without the `settings.create` permission', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user)
        ->get(OrganizationIndustryResource::getUrl('create'))
        ->assertForbidden();
});
