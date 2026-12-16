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
use AdvisingApp\Prospect\Filament\Resources\ProspectStatuses\Pages\CreateProspectStatus;
use AdvisingApp\Prospect\Filament\Resources\ProspectStatuses\ProspectStatusResource;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\Prospect\Models\ProspectStatus;
use AdvisingApp\Prospect\Tests\Tenant\ProspectStatus\RequestFactories\CreateProspectStatusRequestFactory;
use App\Models\User;
use Filament\Forms\Components\Select;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function PHPUnit\Framework\assertCount;
use function PHPUnit\Framework\assertEmpty;
use function Tests\asSuperAdmin;
use function Tests\setStudentManagementEnabled;

test('A successful action on the CreateProspectStatus page', function (): void {
    asSuperAdmin()
        ->get(
            ProspectStatusResource::getUrl('create')
        )
        ->assertSuccessful();

    $request = CreateProspectStatusRequestFactory::new()->create();

    Livewire::test(CreateProspectStatus::class)
        ->fillForm($request)
        ->call('create')
        ->assertHasNoFormErrors();

    assertCount(1, ProspectStatus::all());

    assertDatabaseHas(ProspectStatus::class, $request);
});

test('CreateProspectStatus requires valid data', function (CreateProspectStatusRequestFactory $data, array $errors): void {
    asSuperAdmin();

    Livewire::test(CreateProspectStatus::class)
        ->fillForm(CreateProspectStatusRequestFactory::new($data)->create())
        ->call('create')
        ->assertHasFormErrors($errors);

    assertEmpty(ProspectStatus::all());
})->with(
    [
        'name missing' => [CreateProspectStatusRequestFactory::new()->without('name'), ['name' => 'required']],
        'name not a string' => [CreateProspectStatusRequestFactory::new()->state(['name' => 1]), ['name' => 'string']],
        'name too long' => [CreateProspectStatusRequestFactory::new()->state(['name' => str_repeat('a', 256)]), ['name' => 'max']],
        'color missing' => [CreateProspectStatusRequestFactory::new()->state(['color' => null]), ['color' => 'required']],
        'color not within enum' => [CreateProspectStatusRequestFactory::new()->state(['color' => 'not-a-color']), ['color']],
    ]
);

// Permission Tests

test('CreateProspectStatus is gated with proper access control', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    actingAs($user)
        ->get(
            ProspectStatusResource::getUrl('create')
        )->assertForbidden();

    Livewire::test(CreateProspectStatus::class)
        ->assertForbidden();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.create');

    actingAs($user)
        ->get(
            ProspectStatusResource::getUrl('create')
        )->assertSuccessful();

    $request = collect(CreateProspectStatusRequestFactory::new()->create());

    Livewire::test(CreateProspectStatus::class)
        ->fillForm($request->toArray())
        ->call('create')
        ->assertHasNoFormErrors();

    assertCount(1, ProspectStatus::all());

    assertDatabaseHas(ProspectStatus::class, $request->toArray());
});

// Case-insensitive uniqueness

it('does not allow creating a prospect status whose name matches another non-deleted prospect status case-insensitively', function (): void {
    asSuperAdmin();

    ProspectStatus::factory()->create(['name' => 'Engaged']);

    Livewire::test(CreateProspectStatus::class)
        ->fillForm(['name' => 'engaged'])
        ->call('create')
        ->assertHasFormErrors(['name' => 'unique']);
});

it('allows creating a prospect status whose name is freed up by a soft-deleted prospect status case-insensitively', function (): void {
    asSuperAdmin();

    $deletedProspectStatus = ProspectStatus::factory()->create(['name' => 'Engaged']);
    $deletedProspectStatus->delete();

    Livewire::test(CreateProspectStatus::class)
        ->fillForm(CreateProspectStatusRequestFactory::new()->state(['name' => 'engaged'])->create())
        ->call('create')
        ->assertHasNoFormErrors();
    assertDatabaseHas(ProspectStatus::class, [
        'name' => 'engaged',
        'deleted_at' => null,
    ]);
});

it('does not allow the converted classification while student management is disabled', function (): void {
    asSuperAdmin();
    setStudentManagementEnabled(false);

    Livewire::test(CreateProspectStatus::class)
        ->assertFormFieldExists('classification', fn (Select $field): bool => ! array_key_exists(SystemProspectClassification::Converted->value, $field->getOptions()))
        ->fillForm(CreateProspectStatusRequestFactory::new()->state(['classification' => SystemProspectClassification::Converted])->create())
        ->call('create')
        ->assertHasFormErrors(['classification']);

    assertEmpty(ProspectStatus::all());
});

it('allows the converted classification while student management is enabled', function (): void {
    asSuperAdmin();

    Livewire::test(CreateProspectStatus::class)
        ->assertFormFieldExists('classification', fn (Select $field): bool => array_key_exists(SystemProspectClassification::Converted->value, $field->getOptions()))
        ->fillForm(CreateProspectStatusRequestFactory::new()->state(['classification' => SystemProspectClassification::Converted])->create())
        ->call('create')
        ->assertHasNoFormErrors();

    assertCount(1, ProspectStatus::where('classification', SystemProspectClassification::Converted)->get());
});
