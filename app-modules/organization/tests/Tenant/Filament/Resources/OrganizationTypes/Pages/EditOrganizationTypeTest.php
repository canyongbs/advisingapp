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
