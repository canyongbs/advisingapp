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

use AdvisingApp\Prospect\Enums\SystemProspectClassification;
use AdvisingApp\Prospect\Filament\Resources\ProspectStatuses\Pages\EditProspectStatus;
use AdvisingApp\Prospect\Filament\Resources\ProspectStatuses\ProspectStatusResource;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\Prospect\Models\ProspectStatus;
use AdvisingApp\Prospect\Tests\Tenant\ProspectStatus\RequestFactories\EditProspectStatusRequestFactory;
use App\Models\User;
use Filament\Forms\Components\Select;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function PHPUnit\Framework\assertEquals;
use function Tests\asSuperAdmin;
use function Tests\setStudentManagementEnabled;

test('A successful action on the EditProspectStatus page', function (): void {
    $prospectStatus = ProspectStatus::factory()->create();

    asSuperAdmin()
        ->get(
            ProspectStatusResource::getUrl('edit', [
                'record' => $prospectStatus->getRouteKey(),
            ])
        )
        ->assertSuccessful();

    $editRequest = EditProspectStatusRequestFactory::new()->create();

    Livewire::test(EditProspectStatus::class, [
        'record' => $prospectStatus->getRouteKey(),
    ])
        ->assertFormSet([
            'classification' => $prospectStatus->classification,
            'name' => $prospectStatus->name,
            'color' => $prospectStatus->color,
        ])
        ->fillForm($editRequest)
        ->call('save')
        ->assertHasNoFormErrors();

    assertEquals($editRequest['name'], $prospectStatus->fresh()->name);
    assertEquals($editRequest['classification'], $prospectStatus->fresh()->classification);

    assertEquals($editRequest['color'], $prospectStatus->fresh()->color->value);
});

test('EditProspectStatus requires valid data', function (EditProspectStatusRequestFactory $data, array $errors): void {
    asSuperAdmin();

    $prospectStatus = ProspectStatus::factory()->create();

    Livewire::test(EditProspectStatus::class, [
        'record' => $prospectStatus->getRouteKey(),
    ])
        ->assertFormSet([
            'classification' => $prospectStatus->classification,
            'name' => $prospectStatus->name,
            'color' => $prospectStatus->color,
        ])
        ->fillForm(EditProspectStatusRequestFactory::new($data)->create())
        ->call('save')
        ->assertHasFormErrors($errors);

    assertDatabaseHas(ProspectStatus::class, $prospectStatus->toArray());
})->with(
    [
        'name missing' => [EditProspectStatusRequestFactory::new()->state(['name' => null]), ['name' => 'required']],
        'name not a string' => [EditProspectStatusRequestFactory::new()->state(['name' => 1]), ['name' => 'string']],
        'name too long' => [EditProspectStatusRequestFactory::new()->state(['name' => str_repeat('a', 256)]), ['name' => 'max']],
        'color missing' => [EditProspectStatusRequestFactory::new()->state(['color' => null]), ['color' => 'required']],
        'color not within enum' => [EditProspectStatusRequestFactory::new()->state(['color' => 'not-a-color']), ['color']],
    ]
);

// Permission Tests

test('EditProspectStatus is gated with proper access control', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    $prospectStatus = ProspectStatus::factory()->create();

    actingAs($user)
        ->get(
            ProspectStatusResource::getUrl('edit', [
                'record' => $prospectStatus,
            ])
        )->assertForbidden();

    Livewire::test(EditProspectStatus::class, [
        'record' => $prospectStatus->getRouteKey(),
    ])
        ->assertForbidden();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.update');

    actingAs($user)
        ->get(
            ProspectStatusResource::getUrl('edit', [
                'record' => $prospectStatus,
            ])
        )->assertSuccessful();

    $request = collect(EditProspectStatusRequestFactory::new()->create());

    Livewire::test(EditProspectStatus::class, [
        'record' => $prospectStatus->getRouteKey(),
    ])
        ->fillForm($request->toArray())
        ->call('save')
        ->assertHasNoFormErrors();

    assertEquals($request['name'], $prospectStatus->fresh()->name);

    assertEquals($request['color'], $prospectStatus->fresh()->color->value);
});

test('EditProspectStatus is gated with proper system protection access control', function (): void {
    $prospectStatus = ProspectStatus::factory()->create(['is_system_protected' => true]);

    asSuperAdmin()
        ->get(
            ProspectStatusResource::getUrl('edit', [
                'record' => $prospectStatus,
            ])
        )->assertForbidden();

    Livewire::test(EditProspectStatus::class, [
        'record' => $prospectStatus->getRouteKey(),
    ])
        ->assertForbidden();

    $prospectStatus = ProspectStatus::factory()->create();

    asSuperAdmin()
        ->get(
            ProspectStatusResource::getUrl('edit', [
                'record' => $prospectStatus,
            ])
        )->assertSuccessful();

    $request = collect(EditProspectStatusRequestFactory::new()->create());

    Livewire::test(EditProspectStatus::class, [
        'record' => $prospectStatus->getRouteKey(),
    ])
        ->fillForm($request->toArray())
        ->call('save')
        ->assertHasNoFormErrors();

    assertEquals($request['name'], $prospectStatus->fresh()->name);

    assertEquals($request['color'], $prospectStatus->fresh()->color->value);
});

// Case-insensitive uniqueness

test('allows saving a prospect status with its own existing name', function (): void {
    asSuperAdmin();

    $prospectStatus = ProspectStatus::factory()->create(['name' => 'Engaged']);

    Livewire::test(EditProspectStatus::class, [
        'record' => $prospectStatus->getRouteKey(),
    ])
        ->fillForm(['name' => 'Engaged'])
        ->call('save')
        ->assertHasNoFormErrors(['name']);

    expect($prospectStatus->refresh()->name)->toBe('Engaged');
});

test('allows saving a prospect status with a different casing of its own name', function (): void {
    asSuperAdmin();

    $prospectStatus = ProspectStatus::factory()->create(['name' => 'Engaged']);

    Livewire::test(EditProspectStatus::class, [
        'record' => $prospectStatus->getRouteKey(),
    ])
        ->fillForm(['name' => 'engaged'])
        ->call('save')
        ->assertHasNoFormErrors(['name']);

    expect($prospectStatus->refresh()->name)->toBe('engaged');
});

test('does not allow updating a prospect status to a name matching another non-deleted prospect status case-insensitively', function (): void {
    asSuperAdmin();

    ProspectStatus::factory()->create(['name' => 'Engaged']);
    $prospectStatus = ProspectStatus::factory()->create(['name' => 'Nurturing']);

    Livewire::test(EditProspectStatus::class, [
        'record' => $prospectStatus->getRouteKey(),
    ])
        ->fillForm(['name' => 'engaged'])
        ->call('save')
        ->assertHasFormErrors(['name' => 'unique']);
});

test('allows updating a prospect status to a name freed up by a soft-deleted prospect status case-insensitively', function (): void {
    asSuperAdmin();

    $deletedProspectStatus = ProspectStatus::factory()->create(['name' => 'Engaged']);
    $deletedProspectStatus->delete();

    $prospectStatus = ProspectStatus::factory()->create(['name' => 'Nurturing']);

    Livewire::test(EditProspectStatus::class, [
        'record' => $prospectStatus->getRouteKey(),
    ])
        ->fillForm(['name' => 'engaged'])
        ->call('save')
        ->assertHasNoFormErrors(['name']);

    expect($prospectStatus->refresh()->name)->toBe('engaged');
});

it('returns not found for a converted status while student management is disabled', function (): void {
    $converted = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::Converted]);

    asSuperAdmin();
    setStudentManagementEnabled(false);

    actingAs(auth()->user())
        ->get(ProspectStatusResource::getUrl('edit', ['record' => $converted]))
        ->assertNotFound();
});

it('does not allow changing to the converted classification while student management is disabled', function (): void {
    asSuperAdmin();
    setStudentManagementEnabled(false);

    $prospectStatus = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::New]);

    Livewire::test(EditProspectStatus::class, ['record' => $prospectStatus->getRouteKey()])
        ->assertFormFieldExists('classification', fn (Select $field): bool => ! array_key_exists(SystemProspectClassification::Converted->value, $field->getOptions()))
        ->fillForm(['classification' => SystemProspectClassification::Converted])
        ->call('save')
        ->assertHasFormErrors(['classification']);

    expect($prospectStatus->refresh()->classification)->toBe(SystemProspectClassification::New);
});

it('still allows changing between available classifications while student management is disabled', function (): void {
    asSuperAdmin();
    setStudentManagementEnabled(false);

    $prospectStatus = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::New]);

    Livewire::test(EditProspectStatus::class, ['record' => $prospectStatus->getRouteKey()])
        ->fillForm(['classification' => SystemProspectClassification::Assigned])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($prospectStatus->refresh()->classification)->toBe(SystemProspectClassification::Assigned);
});
