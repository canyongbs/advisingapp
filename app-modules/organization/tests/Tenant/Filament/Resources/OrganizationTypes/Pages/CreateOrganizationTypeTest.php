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
