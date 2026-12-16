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

use AdvisingApp\Organization\Models\Organization;
use AdvisingApp\Prospect\Database\Seeders\ProspectStatusSeeder;
use AdvisingApp\Prospect\Enums\SystemProspectClassification;
use AdvisingApp\Prospect\Filament\Resources\Prospects\Actions\ConvertToStudent;
use AdvisingApp\Prospect\Filament\Resources\Prospects\Actions\DisassociateStudent;
use AdvisingApp\Prospect\Filament\Resources\Prospects\Pages\EditProspect;
use AdvisingApp\Prospect\Filament\Resources\Prospects\Pages\ViewProspect;
use AdvisingApp\Prospect\Filament\Resources\Prospects\ProspectResource;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\Prospect\Models\ProspectStatus;
use AdvisingApp\Prospect\Tests\Tenant\Prospect\RequestFactories\EditProspectRequestFactory;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Models\User;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;
use function Tests\asSuperAdmin;
use function Tests\setStudentManagementEnabled;

// TODO: Write EditProspect page tests
//test('A successful action on the EditProspect page', function () {});
//
//test('EditProspect requires valid data', function ($data, $errors) {})->with([]);

// Permission Tests

test('EditProspect is gated with proper access control', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    $prospect = Prospect::factory()->create();

    actingAs($user)
        ->get(
            ProspectResource::getUrl('edit', [
                'record' => $prospect,
            ])
        )->assertForbidden();

    Livewire::test(EditProspect::class, [
        'record' => $prospect->getRouteKey(),
    ])
        ->assertForbidden();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.*.update');

    actingAs($user)
        ->get(
            ProspectResource::getUrl('edit', [
                'record' => $prospect,
            ])
        )->assertSuccessful();

    // TODO: Finish these tests to ensure changes are allowed
    $request = collect(EditProspectRequestFactory::new()->create());

    Livewire::test(EditProspect::class, [
        'record' => $prospect->getRouteKey(),
    ])
        ->fillForm($request->toArray())
        ->call('save')
        ->assertHasNoFormErrors();

    expect($prospect->fresh()->status_id)->toEqual($request->get('status_id'))
        ->and($prospect->fresh()->source_id)->toEqual($request->get('source_id'))
        ->and($prospect->fresh()->first_name)->toEqual($request->get('first_name'))
        ->and($prospect->fresh()->last_name)->toEqual($request->get('last_name'))
        ->and($prospect->fresh()->full_name)->toEqual($request->get('full_name'))
        ->and($prospect->fresh()->preferred)->toEqual($request->get('preferred'))
        ->and($prospect->fresh()->description)->toEqual($request->get('description'))
        ->and($prospect->fresh()->birthdate->toDateString())->toEqual($request->get('birthdate'))
        ->and($prospect->fresh()->hsgrad)->toEqual($request->get('hsgrad'))
        ->and($prospect->fresh()->created_by_id)->toEqual($request->get('created_by_id'));
});

test('convert action visible when prospect is not converted to student', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    $prospect = Prospect::factory()->create();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.*.update');

    actingAs($user);

    Livewire::test(EditProspect::class, [
        'record' => $prospect->getRouteKey(),
    ])
        ->assertSuccessful()
        ->assertActionVisible(ConvertToStudent::class)
        ->assertActionHidden(DisassociateStudent::class);
});

test('edit page is forbidden when prospect is converted to student', function (): void {
    $user = User::factory()->licensed([Prospect::getLicenseType(), Student::getLicenseType()])->create();

    $prospect = Prospect::factory()
        ->for(Student::factory(), 'student')
        ->create();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.*.update');

    actingAs($user);

    Livewire::test(EditProspect::class, [
        'record' => $prospect->getRouteKey(),
    ])
        ->assertForbidden();
});

it('hides the convert and disassociate actions while student management is off', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.*.update');

    $converted = Prospect::factory()->for(Student::factory(), 'student')->create();
    $unconverted = Prospect::factory()->create();

    setStudentManagementEnabled(false);

    actingAs($user);

    foreach ([$converted, $unconverted] as $prospect) {
        Livewire::test(EditProspect::class, [
            'record' => $prospect->getRouteKey(),
        ])
            ->assertSuccessful()
            ->assertActionHidden(ConvertToStudent::class)
            ->assertActionHidden(DisassociateStudent::class);
    }
});

it('restores the lock and disassociate action when student management is turned back on', function (): void {
    $user = User::factory()->licensed([Prospect::getLicenseType(), Student::getLicenseType()])->create();
    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.*.view');
    $user->givePermissionTo('prospect.*.update');

    $student = Student::factory()->create();
    $prospect = Prospect::factory()->for($student, 'student')->create();

    actingAs($user);

    setStudentManagementEnabled(false);

    Livewire::test(EditProspect::class, ['record' => $prospect->getRouteKey()])
        ->assertSuccessful()
        ->assertActionHidden(DisassociateStudent::class);

    setStudentManagementEnabled(true);

    Livewire::test(EditProspect::class, ['record' => $prospect->getRouteKey()])
        ->assertForbidden();

    Livewire::test(ViewProspect::class, ['record' => $prospect->getRouteKey()])
        ->assertActionVisible(DisassociateStudent::class);

    expect($prospect->fresh()->student_id)->toBe($student->getKey());
});

it('allows updating a converted prospect while student management is off', function (): void {
    setStudentManagementEnabled(false);

    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo('prospect.*.update');

    $prospect = Prospect::factory()->for(Student::factory(), 'student')->create();

    expect(Gate::forUser($user)->allows('update', $prospect))->toBeTrue();
});

it('still requires the update permission for a converted prospect while student management is off', function (): void {
    setStudentManagementEnabled(false);

    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    $prospect = Prospect::factory()->for(Student::factory(), 'student')->create();

    expect(Gate::forUser($user)->inspect('update', $prospect)->message())
        ->toBe('You do not have permission to update this prospect.');
});

it('allows updating a prospect whose student is archived while student management is on', function (): void {
    setStudentManagementEnabled(true);

    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo('prospect.*.update');

    $student = Student::factory()->create();
    $prospect = Prospect::factory()->for($student, 'student')->create();

    $student->delete();

    expect(Gate::forUser($user)->allows('update', $prospect->refresh()))->toBeTrue();
});

test('convert prospect to student', function (): void {
    $user = User::factory()->licensed([Prospect::getLicenseType(), Student::getLicenseType()])->create();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.*.update');

    actingAs($user);

    seed([
        ProspectStatusSeeder::class,
    ]);

    $prospect = Prospect::factory()
        ->create();

    $student = Student::factory()
        ->create();

    Livewire::test(EditProspect::class, [
        'record' => $prospect->getRouteKey(),
    ])
        ->callAction(
            ConvertToStudent::class,
            data: ['student_id' => $student->getKey()]
        )->assertSuccessful();

    $prospect->refresh();

    $status = ProspectStatus::query()
        ->where('classification', 'converted')
        ->where('name', 'Converted')
        ->where('is_system_protected', true)
        ->firstOrFail();

    expect($prospect)
        ->status->toEqual($status);

    expect($prospect->student)
        ->sisid->toBe($student->sisid)
        ->full_name->toBe($student->full_name)
        ->email->toBe($student->email);
});

test('the convert action does not attach an archived student even when their id is submitted', function (): void {
    $user = User::factory()->licensed([Prospect::getLicenseType(), Student::getLicenseType()])->create();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.*.update');

    actingAs($user);

    seed([
        ProspectStatusSeeder::class,
    ]);

    $prospect = Prospect::factory()->create();
    $statusId = $prospect->status_id;

    $student = Student::factory()->create();
    $student->archive();

    Livewire::test(EditProspect::class, [
        'record' => $prospect->getRouteKey(),
    ])
        ->callAction(
            ConvertToStudent::class,
            data: ['student_id' => $student->getKey()]
        );

    $prospect->refresh();

    expect($prospect->student)->toBeNull()
        ->and($prospect->status_id)->toBe($statusId);
});

test('the convert action does not offer archived students', function (): void {
    $user = User::factory()->licensed([Prospect::getLicenseType(), Student::getLicenseType()])->create();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.*.update');

    actingAs($user);

    seed([
        ProspectStatusSeeder::class,
    ]);

    $prospect = Prospect::factory()->create();

    $active = Student::factory()->create();
    $archived = Student::factory()->create();
    $archived->archive();

    Livewire::test(EditProspect::class, ['record' => $prospect->getRouteKey()])
        ->mountAction(ConvertToStudent::class)
        ->assertSchemaComponentExists('student_id', checkComponentUsing: function (Select $field) use ($active, $archived): bool {
            $sisids = array_map(strval(...), array_keys($field->getSearchResults('')));

            expect($sisids)->toContain($active->getKey())
                ->and($sisids)->not->toContain($archived->getKey());

            return true;
        });
});

it('can change the organization of a prospect', function (?string $organizationId): void {
    asSuperAdmin();

    $prospect = Prospect::factory()->for(Organization::factory())->create();

    Livewire::test(EditProspect::class, ['record' => $prospect->getRouteKey()])
        ->fillForm(['organization_id' => $organizationId])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($prospect->refresh()->organization_id)->toBe($organizationId);
})->with([
    'to another organization' => fn (): string => Organization::factory()->create()->getKey(),
    'to no organization' => [null],
]);

it('affiliates an unaffiliated prospect with the organization matching its email address when edited', function (): void {
    asSuperAdmin();

    $organization = Organization::factory()->create(['domains' => [['domain' => 'acme.edu']]]);

    $prospect = Prospect::factory()->create();
    $prospect->primaryEmailAddress->update(['address' => 'person@acme.edu']);

    Livewire::test(EditProspect::class, ['record' => $prospect->getRouteKey()])
        ->fillForm(['preferred' => 'Updated'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($prospect->refresh()->organization_id)->toBe($organization->getKey());
});

it('keeps the organization chosen when editing a prospect with an email address matching another organization', function (): void {
    asSuperAdmin();

    Organization::factory()->create(['domains' => [['domain' => 'acme.edu']]]);
    $organization = Organization::factory()->create();

    $prospect = Prospect::factory()->create();
    $prospect->primaryEmailAddress->update(['address' => 'person@acme.edu']);

    Livewire::test(EditProspect::class, ['record' => $prospect->getRouteKey()])
        ->fillForm(['organization_id' => $organization->getKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($prospect->refresh()->organization_id)->toBe($organization->getKey());
});

it('keeps the current converted status on a prospect while student management is off, but does not allow choosing it again', function (): void {
    asSuperAdmin();
    setStudentManagementEnabled(false);

    $converted = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::Converted]);
    $new = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::New]);

    $prospect = Prospect::factory()
        ->for(Student::factory(), 'student')
        ->for($converted, 'status')
        ->create(['preferred' => 'Original']);

    $component = Livewire::test(EditProspect::class, ['record' => $prospect->getRouteKey()])
        ->assertSchemaStateSet(['status_id' => $converted->getKey()])
        ->fillForm(['preferred' => 'Updated'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($prospect->refresh())
        ->preferred->toBe('Updated')
        ->status_id->toBe($converted->getKey());

    $component
        ->fillForm(['status_id' => $new->getKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($prospect->refresh()->status_id)->toBe($new->getKey());

    $component
        ->fillForm(['status_id' => $converted->getKey()])
        ->call('save')
        ->assertHasFormErrors(['status_id']);

    expect($prospect->refresh()->status_id)->toBe($new->getKey());
});

it('does not allow choosing a converted status on a prospect without one while student management is off', function (): void {
    asSuperAdmin();
    setStudentManagementEnabled(false);

    $converted = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::Converted]);
    $prospect = Prospect::factory()
        ->for(ProspectStatus::factory()->create(['classification' => SystemProspectClassification::New]), 'status')
        ->create();

    Livewire::test(EditProspect::class, ['record' => $prospect->getRouteKey()])
        ->fillForm(['status_id' => $converted->getKey()])
        ->call('save')
        ->assertHasFormErrors(['status_id']);
});

it('allows choosing a converted status while student management is on', function (): void {
    asSuperAdmin();
    setStudentManagementEnabled(true);

    $converted = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::Converted]);
    $prospect = Prospect::factory()
        ->for(ProspectStatus::factory()->create(['classification' => SystemProspectClassification::New]), 'status')
        ->create();

    Livewire::test(EditProspect::class, ['record' => $prospect->getRouteKey()])
        ->fillForm(['status_id' => $converted->getKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($prospect->refresh()->status_id)->toBe($converted->getKey());
});
