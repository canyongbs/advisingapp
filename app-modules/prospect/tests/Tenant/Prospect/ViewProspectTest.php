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

use AdvisingApp\Authorization\Enums\LicenseType;
use AdvisingApp\Organization\Models\Organization;
use AdvisingApp\Prospect\Database\Seeders\ProspectStatusSeeder;
use AdvisingApp\Prospect\Filament\Resources\Prospects\Actions\ConvertToStudent;
use AdvisingApp\Prospect\Filament\Resources\Prospects\Actions\DisassociateStudent;
use AdvisingApp\Prospect\Filament\Resources\Prospects\Pages\ManageProspectCareTeam;
use AdvisingApp\Prospect\Filament\Resources\Prospects\Pages\ManageProspectConcerns;
use AdvisingApp\Prospect\Filament\Resources\Prospects\Pages\ManageProspectSubscriptions;
use AdvisingApp\Prospect\Filament\Resources\Prospects\Pages\ManageProspectTasks;
use AdvisingApp\Prospect\Filament\Resources\Prospects\Pages\ViewProspect;
use AdvisingApp\Prospect\Filament\Resources\Prospects\ProspectResource;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\Prospect\Models\ProspectAddress;
use AdvisingApp\Prospect\Models\ProspectEmailAddress;
use AdvisingApp\Prospect\Models\ProspectPhoneNumber;
use AdvisingApp\Prospect\Models\ProspectStatus;
use AdvisingApp\Prospect\Tests\Tenant\Prospect\RequestFactories\EditProspectRequestFactory;
use AdvisingApp\StudentDataModel\Filament\Resources\Students\RelationManagers\ApplicationSubmissionsRelationManager;
use AdvisingApp\StudentDataModel\Filament\Resources\Students\RelationManagers\EngagementFilesRelationManager;
use AdvisingApp\StudentDataModel\Filament\Resources\Students\RelationManagers\EngagementsRelationManager;
use AdvisingApp\StudentDataModel\Filament\Resources\Students\RelationManagers\EventsRelationManager;
use AdvisingApp\StudentDataModel\Filament\Resources\Students\RelationManagers\FormSubmissionsRelationManager;
use AdvisingApp\StudentDataModel\Filament\Resources\Students\RelationManagers\InteractionsRelationManager;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Enums\RetentionCrmRestriction;
use App\Models\User;
use App\Settings\LicenseSettings;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;
use function Tests\asSuperAdmin;
use function Tests\setOrganizationSupportEnabled;
use function Tests\setStudentManagementEnabled;

// TODO: Write ViewProspectSource page test
//test('The correct details are displayed on the ViewProspect page', function () {});

it('can update a prospect from the profile edit slide-over', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo(['prospect.view-any', 'prospect.*.view', 'prospect.*.update']);

    actingAs($user);

    $prospect = Prospect::factory()->create(['preferred' => 'Original']);
    $request = EditProspectRequestFactory::new()->state(['preferred' => 'Updated'])->create();
    $action = TestAction::make('edit')->schemaComponent('profile-information::section', schema: 'profile');

    Livewire::test(ViewProspect::class, ['record' => $prospect->getRouteKey()])
        ->assertActionExists($action, fn (Action $action): bool => $action->isModalSlideOver() && blank($action->getUrl()))
        ->mountAction($action)
        ->assertSchemaStateSet(['preferred' => 'Original'])
        ->fillForm($request)
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified()
        ->assertNoRedirect();

    expect($prospect->refresh())->preferred->toBe('Updated');
});

it('updates primary associations when saving the profile edit slide-over', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo(['prospect.view-any', 'prospect.*.view', 'prospect.*.update']);

    actingAs($user);

    $prospect = Prospect::factory()->create();
    $originalEmailAddress = $prospect->emailAddresses()->sole();
    $originalPhoneNumber = $prospect->phoneNumbers()->sole();
    $originalAddress = $prospect->addresses()->sole();

    $emailAddress = ProspectEmailAddress::factory()->for($prospect)->create(['order' => 2]);
    $phoneNumber = ProspectPhoneNumber::factory()->for($prospect)->createQuietly([
        'number' => '+12025550123',
        'order' => 2,
    ]);
    $address = ProspectAddress::factory()->for($prospect)->create(['order' => 2]);

    expect($prospect)
        ->primary_email_id->toBe($originalEmailAddress->getKey())
        ->primary_phone_id->toBe($originalPhoneNumber->getKey())
        ->primary_address_id->toBe($originalAddress->getKey());

    $action = TestAction::make('edit')->schemaComponent('profile-information::section', schema: 'profile');

    $livewire = Livewire::test(ViewProspect::class, ['record' => $prospect->getRouteKey()])
        ->assertActionExists($action, fn (Action $action): bool => $action->isModalSlideOver() && blank($action->getUrl()))
        ->mountAction($action);

    $state = $livewire->get('mountedActions.0.data');

    // Livewire keeps existing key order when setting an array, so the repeaters are cleared before reordering.
    $livewire
        ->fillForm([
            'emailAddresses' => [],
            'phoneNumbers' => [],
            'addresses' => [],
        ])
        ->fillForm([
            'emailAddresses' => array_reverse($state['emailAddresses'], preserve_keys: true),
            'phoneNumbers' => array_reverse($state['phoneNumbers'], preserve_keys: true),
            'addresses' => array_reverse($state['addresses'], preserve_keys: true),
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($prospect->refresh())
        ->primary_email_id->toBe($emailAddress->getKey())
        ->primary_phone_id->toBe($phoneNumber->getKey())
        ->primary_address_id->toBe($address->getKey());
});

it('shows the organization in the profile information', function (): void {
    asSuperAdmin();

    $prospect = Prospect::factory()->for(Organization::factory()->state(['name' => 'Acme Industries']))->create();

    Livewire::test(ViewProspect::class, ['record' => $prospect->getRouteKey()])
        ->assertSchemaComponentStateSet('organization.name', 'Acme Industries', 'profile');
});

it('hides the organization in the profile information when organization support is disabled', function (): void {
    setOrganizationSupportEnabled(false);

    asSuperAdmin();

    $prospect = Prospect::factory()->for(Organization::factory())->create();

    Livewire::test(ViewProspect::class, ['record' => $prospect->getRouteKey()])
        ->assertSchemaComponentHidden('organization.name', 'profile');
});

// Permission Tests

test('ViewProspect is gated with proper access control', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    $prospect = Prospect::factory()->create();

    actingAs($user)
        ->get(
            ProspectResource::getUrl('view', [
                'record' => $prospect,
            ])
        )->assertForbidden();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.*.view');

    actingAs($user)
        ->get(
            ProspectResource::getUrl('view', [
                'record' => $prospect,
            ])
        )->assertSuccessful();
});

it('does not allow editing a prospect from the profile without update permission', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo(['prospect.view-any', 'prospect.*.view']);

    actingAs($user);

    $prospect = Prospect::factory()->create();

    Livewire::test(ViewProspect::class, ['record' => $prospect->getRouteKey()])
        ->assertActionDoesNotExist(TestAction::make('edit')->schemaComponent('profile-information::section', schema: 'profile'));
});

it('does not allow editing a converted prospect from the profile', function (): void {
    $user = User::factory()->licensed([Prospect::getLicenseType(), Student::getLicenseType()])->create();
    $user->givePermissionTo(['prospect.view-any', 'prospect.*.view', 'prospect.*.update']);

    actingAs($user);

    $prospect = Prospect::factory()
        ->for(Student::factory(), 'student')
        ->create();

    Livewire::test(ViewProspect::class, ['record' => $prospect->getRouteKey()])
        ->assertActionDoesNotExist(TestAction::make('edit')->schemaComponent('profile-information::section', schema: 'profile'));
});

test('convert action visible when prospect is not converted to student', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    $prospect = Prospect::factory()->create();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.*.view');
    $user->givePermissionTo('prospect.*.update');

    actingAs($user);

    Livewire::test(ViewProspect::class, [
        'record' => $prospect->getRouteKey(),
    ])
        ->assertSuccessful()
        ->assertActionVisible(ConvertToStudent::class)
        ->assertActionHidden(DisassociateStudent::class);
});

test('disassociate student action visible when prospect is converted to student', function (): void {
    $user = User::factory()->licensed([Prospect::getLicenseType(), Student::getLicenseType()])->create();

    $prospect = Prospect::factory()
        ->for(Student::factory(), 'student')
        ->create();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.*.view');
    $user->givePermissionTo('prospect.*.update');

    actingAs($user);

    Livewire::test(ViewProspect::class, [
        'record' => $prospect->getRouteKey(),
    ])
        ->assertSuccessful()
        ->assertActionVisible(DisassociateStudent::class)
        ->assertActionHidden(ConvertToStudent::class);
});

test('hides both header actions while student management is off', function (bool $converted): void {
    $user = User::factory()->licensed([Prospect::getLicenseType(), Student::getLicenseType()])->create();
    $user->givePermissionTo(['prospect.view-any', 'prospect.*.view', 'prospect.*.update']);

    actingAs($user);

    $prospect = $converted
        ? Prospect::factory()->for(Student::factory(), 'student')->create()
        : Prospect::factory()->create();

    setStudentManagementEnabled(false);

    Livewire::test(ViewProspect::class, ['record' => $prospect->getRouteKey()])
        ->assertSuccessful()
        ->assertActionHidden(ConvertToStudent::class)
        ->assertActionHidden(DisassociateStudent::class);
})->with([
    'converted' => true,
    'unconverted' => false,
]);

test('a care team restricted user sees disassociate but not convert for a locked prospect', function (): void {
    $user = User::factory()->licensed(LicenseType::cases())->create([
        'retention_crm_restriction' => RetentionCrmRestriction::CareTeamMember,
    ]);
    $user->givePermissionTo(['prospect.view-any', 'prospect.*.view', 'prospect.*.update']);

    actingAs($user);

    $student = Student::factory()->create();
    $prospect = Prospect::factory()->for($student, 'student')->create();

    expect(Student::find($student->sisid))->toBeNull();

    Livewire::test(ViewProspect::class, ['record' => $prospect->getRouteKey()])
        ->assertSuccessful()
        ->assertActionVisible(DisassociateStudent::class)
        ->assertActionHidden(ConvertToStudent::class);
});

test('convert prospect to student', function (): void {
    $user = User::factory()->licensed([Prospect::getLicenseType(), Student::getLicenseType()])->create();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.*.view');
    $user->givePermissionTo('prospect.*.update');

    actingAs($user);

    seed([
        ProspectStatusSeeder::class,
    ]);

    $prospect = Prospect::factory()
        ->create();

    $student = Student::factory()
        ->create();

    Livewire::test(ViewProspect::class, [
        'record' => $prospect->getKey(),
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

test('disassociate student from prospect', function (): void {
    $user = User::factory()->licensed([Prospect::getLicenseType(), Student::getLicenseType()])->create();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.*.view');
    $user->givePermissionTo('prospect.*.update');

    actingAs($user);

    seed([
        ProspectStatusSeeder::class,
    ]);

    $prospect = Prospect::factory()
        ->for(Student::factory(), 'student')
        ->create();

    Livewire::test(ViewProspect::class, [
        'record' => $prospect->getRouteKey(),
    ])
        ->callAction(
            DisassociateStudent::class,
        )->assertSuccessful();

    $prospect->refresh();

    $status = ProspectStatus::query()
        ->where('classification', 'new')
        ->where('name', 'New')
        ->where('is_system_protected', true)
        ->firstOrFail();

    expect($prospect)
        ->status->toEqual($status);

    expect($prospect->student()->exists())->toBeFalse();
});

test('can see prospect converted to student badge on', function (string $pages): void {
    $user = User::factory()->licensed([Prospect::getLicenseType(), Student::getLicenseType()])->create();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.*.view');
    $user->givePermissionTo('prospect.*.update');

    $user->givePermissionTo('engagement.view-any');
    $user->givePermissionTo('engagement.*.view');

    $user->givePermissionTo('student.view-any');

    $user->givePermissionTo('concern.view-any');

    $user->givePermissionTo('user.view-any');

    $user->givePermissionTo('engagement.view-any');

    $user->givePermissionTo('engagement_file.view-any');

    $user->givePermissionTo('interaction.view-any');

    $user->givePermissionTo('task.*.view');

    $user->givePermissionTo('task.view-any');

    $user->givePermissionTo('care_team.view-any');

    $user->givePermissionTo('event_attendee.view-any');

    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    $prospect = Prospect::factory()
        ->for(Student::factory(), 'student')
        ->create();

    Livewire::test($pages, [
        'record' => $prospect->getRouteKey(),
    ])
        ->assertSeeHtml('data-identifier="prospect_converted_to_student"');
})
    ->with([
        ViewProspect::class,
        ManageProspectConcerns::class,
        ManageProspectSubscriptions::class,
        ManageProspectTasks::class,
        ManageProspectCareTeam::class,
    ]);

test('hides the converted badge while student management is off', function (string $pages): void {
    $user = User::factory()->licensed([Prospect::getLicenseType(), Student::getLicenseType()])->create();

    $user->givePermissionTo([
        'prospect.view-any',
        'prospect.*.view',
        'prospect.*.update',
        'engagement.view-any',
        'engagement.*.view',
        'student.view-any',
        'concern.view-any',
        'user.view-any',
        'engagement_file.view-any',
        'interaction.view-any',
        'task.*.view',
        'task.view-any',
        'care_team.view-any',
        'event_attendee.view-any',
        'settings.view-any',
    ]);

    actingAs($user);

    $prospect = Prospect::factory()
        ->for(Student::factory(), 'student')
        ->create();

    expect(Livewire::test($pages, ['record' => $prospect->getRouteKey()])->html())
        ->toContain('data-identifier="prospect_converted_to_student"');

    setStudentManagementEnabled(false);

    expect(Livewire::test($pages, ['record' => $prospect->getRouteKey()])->html())
        ->not->toContain('data-identifier="prospect_converted_to_student"');
})
    ->with([
        ViewProspect::class,
        ManageProspectConcerns::class,
        ManageProspectTasks::class,
    ]);

test('shows the lock icon on the followers page only while student management is on', function (): void {
    asSuperAdmin();

    $prospect = Prospect::factory()
        ->for(Student::factory(), 'student')
        ->create();

    expect(Livewire::test(ManageProspectSubscriptions::class, ['record' => $prospect->getRouteKey()])->html())
        ->toContain('Prospect is converted to Student');

    setStudentManagementEnabled(false);

    expect(Livewire::test(ManageProspectSubscriptions::class, ['record' => $prospect->getRouteKey()])->html())
        ->not->toContain('Prospect is converted to Student');
});

test('renders the EngagementsRelationManager based on proper access', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    $prospect = Prospect::factory()->create();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.*.view');

    actingAs($user);

    $relationManager = EngagementsRelationManager::class;

    Livewire::test(ViewProspect::class, [
        'record' => $prospect->getKey(),
    ])
        ->assertOk()
        ->assertDontSeeLivewire($relationManager);

    $user->givePermissionTo('engagement.view-any');

    Livewire::test(ViewProspect::class, [
        'record' => $prospect->getKey(),
    ])
        ->assertOk()
        ->assertSeeLivewire($relationManager);

    $user->revokePermissionTo('engagement.view-any');

    Livewire::test(ViewProspect::class, [
        'record' => $prospect->getKey(),
    ])
        ->assertOk()
        ->assertDontSeeLivewire($relationManager);

    $user->givePermissionTo('engagement_response.view-any');

    Livewire::test(ViewProspect::class, [
        'record' => $prospect->getKey(),
    ])
        ->assertOk()
        ->assertSeeLivewire($relationManager);

    $user->givePermissionTo('engagement.view-any');

    Livewire::test(ViewProspect::class, [
        'record' => $prospect->getKey(),
    ])
        ->assertOk()
        ->assertSeeLivewire($relationManager);
});

test('renders the InteractionsRelationManager based on proper access', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    $prospect = Prospect::factory()->create();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.*.view');

    actingAs($user);

    $relationManager = InteractionsRelationManager::class;

    Livewire::test(ViewProspect::class, [
        'record' => $prospect->getKey(),
    ])
        ->assertOk()
        ->assertDontSeeLivewire($relationManager);

    $user->givePermissionTo('interaction.view-any');

    Livewire::test(ViewProspect::class, [
        'record' => $prospect->getKey(),
    ])
        ->assertOk()
        ->assertSeeLivewire($relationManager);
});

test('renders the EngagementFilesRelationManager based on proper access', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    $prospect = Prospect::factory()->create();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.*.view');

    actingAs($user);

    $relationManager = EngagementFilesRelationManager::class;

    Livewire::test(ViewProspect::class, [
        'record' => $prospect->getKey(),
    ])
        ->assertOk()
        ->assertDontSeeLivewire($relationManager);

    $user->givePermissionTo('engagement_file.view-any');

    Livewire::test(ViewProspect::class, [
        'record' => $prospect->getKey(),
    ])
        ->assertOk()
        ->assertSeeLivewire($relationManager);
});

test('renders the FormSubmissionsRelationManager based on Feature access', function (): void {
    $prospect = Prospect::factory()->create();

    $licenseSettings = app(LicenseSettings::class);

    $licenseSettings->data->addons->onlineForms = false;

    $licenseSettings->save();

    asSuperAdmin();

    $relationManager = FormSubmissionsRelationManager::class;

    Livewire::test(ViewProspect::class, [
        'record' => $prospect->getKey(),
    ])
        ->assertOk()
        ->assertDontSeeLivewire($relationManager);

    $licenseSettings->data->addons->onlineForms = true;

    $licenseSettings->save();

    Livewire::test(ViewProspect::class, [
        'record' => $prospect->getKey(),
    ])
        ->assertOk()
        ->assertSeeLivewire($relationManager);
});

test('renders the EventsRelationManager based on Feature access', function (): void {
    $prospect = Prospect::factory()->create();

    $licenseSettings = app(LicenseSettings::class);

    $licenseSettings->data->addons->eventManagement = false;

    $licenseSettings->save();

    asSuperAdmin();

    $relationManager = EventsRelationManager::class;

    Livewire::test(ViewProspect::class, [
        'record' => $prospect->getKey(),
    ])
        ->assertOk()
        ->assertDontSeeLivewire($relationManager);

    $licenseSettings->data->addons->eventManagement = true;

    $licenseSettings->save();

    Livewire::test(ViewProspect::class, [
        'record' => $prospect->getKey(),
    ])
        ->assertOk()
        ->assertSeeLivewire($relationManager);
});

test('renders the ApplicationSubmissionsRelationManager based on Feature access', function (): void {
    $prospect = Prospect::factory()->create();

    $licenseSettings = app(LicenseSettings::class);

    $licenseSettings->data->addons->onlineAdmissions = false;

    $licenseSettings->save();

    asSuperAdmin();

    $relationManager = ApplicationSubmissionsRelationManager::class;

    Livewire::test(ViewProspect::class, [
        'record' => $prospect->getKey(),
    ])
        ->assertOk()
        ->assertDontSeeLivewire($relationManager);

    $licenseSettings->data->addons->onlineAdmissions = true;

    $licenseSettings->save();

    Livewire::test(ViewProspect::class, [
        'record' => $prospect->getKey(),
    ])
        ->assertOk()
        ->assertSeeLivewire($relationManager);
});
