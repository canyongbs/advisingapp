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

use AdvisingApp\Ai\Models\AiThread;
use AdvisingApp\Ai\Models\Prompt;
use AdvisingApp\Ai\Models\PromptUse;
use AdvisingApp\Alert\Actions\GenerateStudentAlertsView;
use AdvisingApp\Alert\Models\AlertConfiguration;
use AdvisingApp\Alert\Presets\AlertPreset;
use AdvisingApp\Application\Database\Seeders\ApplicationSubmissionStateSeeder;
use AdvisingApp\Application\Models\ApplicationSubmission;
use AdvisingApp\Authorization\Enums\LicenseType;
use AdvisingApp\Campaign\Models\Campaign;
use AdvisingApp\Campaign\Models\CampaignAction;
use AdvisingApp\Concern\Enums\SystemConcernStatusClassification;
use AdvisingApp\Concern\Models\Concern;
use AdvisingApp\Concern\Models\ConcernStatus;
use AdvisingApp\Form\Models\Form;
use AdvisingApp\Form\Models\FormSubmission;
use AdvisingApp\Group\Models\Group;
use AdvisingApp\Interaction\Models\Interaction;
use AdvisingApp\MeetingCenter\Managers\CalendarManager;
use AdvisingApp\MeetingCenter\Managers\Contracts\CalendarInterface;
use AdvisingApp\MeetingCenter\Models\BookingGroupAppointment;
use AdvisingApp\MeetingCenter\Models\Calendar;
use AdvisingApp\MeetingCenter\Models\CalendarEvent;
use AdvisingApp\MeetingCenter\Models\Event;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\Report\Enums\TrackedEventType;
use AdvisingApp\Report\Models\TrackedEventCount;
use AdvisingApp\ResourceHub\Models\ResourceHubArticle;
use AdvisingApp\ResourceHub\Models\ResourceHubCategory;
use AdvisingApp\StudentDataModel\Models\Student;
use AdvisingApp\Survey\Models\Survey;
use AdvisingApp\Survey\Models\SurveySubmission;
use AdvisingApp\Task\Models\Task;
use App\Http\Middleware\CheckOlympusKey;
use App\Models\User;
use App\Settings\LicenseSettings;
use Carbon\CarbonImmutable;
use Mockery\MockInterface;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\seed;
use function Pest\Laravel\withoutMiddleware;

beforeEach(function (): void {
    withoutMiddleware(CheckOlympusKey::class);
});

it('checks the API returns users', function (): void {
    $randomRecords = random_int(1, 10);

    User::factory()->count($randomRecords)->create();

    $softDeleteUser = User::factory()->create();
    $softDeleteUser->delete();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['users'])->toBe($randomRecords);
});

it('checks the API returns AI Users', function (): void {
    $randomRecords = random_int(1, 10);

    $licenseSettings = app(LicenseSettings::class);

    $licenseSettings->data->limits->conversationalAiSeats = $randomRecords + 1;
    $licenseSettings->save();

    User::factory()->count($randomRecords)->licensed([LicenseType::ConversationalAi])->create();

    $softDeleteAiUser = User::factory()->licensed([LicenseType::ConversationalAi])->create();
    $softDeleteAiUser->delete();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['ai_users'])->toBe($randomRecords);
});

it('checks the API returns AI Exchanges', function (): void {
    TrackedEventCount::factory()->create([
        'type' => TrackedEventType::AiExchange,
    ]);

    TrackedEventCount::factory()->create([
        'type' => TrackedEventType::AiThreadSaved,
    ]);

    $totalExchanges = TrackedEventCount::where('type', TrackedEventType::AiExchange)->value('count');

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['ai_exchanges'])->toBe($totalExchanges);
});

it('checks the API returns Saved AI Chats', function (): void {
    $randomRecords = random_int(1, 10);

    AiThread::factory()->count($randomRecords)->saved()->create();

    $softDeleteAiThread = AiThread::factory()->saved()->create();
    $softDeleteAiThread->delete();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['saved_ai_chats'])->toBe($randomRecords);
});

it('checks the API returns Saved Prompts', function (): void {
    $randomRecords = random_int(1, 10);

    Prompt::factory()->count($randomRecords)->create();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['saved_prompts'])->toBe($randomRecords);
});

it('checks the API returns Prompts Inserted', function (): void {
    $randomRecords = random_int(1, 10);

    PromptUse::factory()->count($randomRecords)->create();

    $softDeletePromptUse = PromptUse::factory()->create();
    $softDeletePromptUse->delete();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['prompts_inserted'])->toBe($randomRecords);
});

it('checks the API returns Retention CRM Users', function (): void {
    $randomRecords = random_int(1, 10);

    $licenseSettings = app(LicenseSettings::class);

    $licenseSettings->data->limits->retentionCrmSeats = $randomRecords + 1;
    $licenseSettings->save();

    User::factory()->count($randomRecords)->licensed([LicenseType::RetentionCrm])->create();

    $softDeleteRetentionCrmUser = User::factory()->licensed([LicenseType::RetentionCrm])->create();
    $softDeleteRetentionCrmUser->delete();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['retention_crm_users'])->toBe($randomRecords);
});

it('checks the API returns Recruitment CRM Users', function (): void {
    $randomRecords = random_int(1, 10);

    $licenseSettings = app(LicenseSettings::class);

    $licenseSettings->data->limits->recruitmentCrmSeats = $randomRecords + 1;
    $licenseSettings->save();

    User::factory()->count($randomRecords)->licensed([LicenseType::RecruitmentCrm])->create();

    $softDeleteRecruitmentCrmUser = User::factory()->licensed([LicenseType::RecruitmentCrm])->create();
    $softDeleteRecruitmentCrmUser->delete();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['recruitment_crm_users'])->toBe($randomRecords);
});

it('checks the API returns Student Records', function (): void {
    $randomRecords = random_int(1, 10);

    $totalRecords = $randomRecords + (Student::count());

    Student::factory()->count($randomRecords)->create();

    $softDeleteStudent = Student::factory()->create();
    $softDeleteStudent->delete();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['student_records'])->toBe($totalRecords);
});

it('checks the API returns Prospects Records', function (): void {
    $randomRecords = random_int(1, 10);

    Prospect::factory()->count($randomRecords)->create();

    $softDeleteProspect = Prospect::factory()->create();
    $softDeleteProspect->delete();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['prospect_records'])->toBe($randomRecords);
});

it('checks the API returns Campaigns', function (): void {
    $randomRecords = random_int(1, 10);

    Campaign::factory()->count($randomRecords)->create();

    $softDeleteCampaign = Campaign::factory()->create();
    $softDeleteCampaign->delete();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['campaigns'])->toBe($randomRecords);
});

it('checks the API returns Journey Steps Executed', function (): void {
    $randomRecords = random_int(1, 10);

    CampaignAction::factory()->count($randomRecords)->create();

    $softDeleteCampaignAction = CampaignAction::factory()->finishedAt()->create();
    $softDeleteCampaignAction->delete();

    CampaignAction::factory()->count($randomRecords)->finishedAt()->create();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['journey_steps_executed'])->toBe($randomRecords);
});

it('checks the API returns Tasks', function (): void {
    $randomRecords = random_int(1, 10);

    Task::factory()->count($randomRecords)->create(['is_confidential' => false]);

    $softDeleteTask = Task::factory()->create(['is_confidential' => false]);
    $softDeleteTask->delete();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['tasks'])->toBe($randomRecords);
});

it('checks the API returns Concerns', function (): void {
    $randomRecords = random_int(1, 10);

    Concern::factory()->count($randomRecords)->create();

    $softDeleteConcern = Concern::factory()->create();
    $softDeleteConcern->delete();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['concerns'])->toBe($randomRecords);
});

it('checks the API returns Interactions', function (): void {
    $randomRecords = random_int(1, 10);

    Interaction::factory()->count($randomRecords)->create();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['interactions'])->toBe($randomRecords);
});

it('checks the API returns Alerts Grouped by Alert Type', function (): void {
    AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::ConcernRaised])
        ->enabled()
        ->create();

    $activeStatus = ConcernStatus::factory()->create([
        'classification' => SystemConcernStatusClassification::Active,
    ]);

    $student = Student::factory()->create();

    Concern::factory()->create([
        'concern_type' => $student->getMorphClass(),
        'concern_id' => $student->getKey(),
        'status_id' => $activeStatus->id,
    ]);

    app(GenerateStudentAlertsView::class)->execute();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['alerts_by_alert_type'])->toBeArray();
    expect($data['alerts_by_alert_type']['concern_raised'])->toBe(1);
    expect($data['alerts_by_alert_type']['new_student'])->toBeInt();
});

it('checks the API returns Groups', function (): void {
    $randomRecords = random_int(1, 10);

    Group::factory()->count($randomRecords)->create();

    $softDeleteGroup = Group::factory()->create();
    $softDeleteGroup->delete();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['groups'])->toBe($randomRecords);
});

it('checks the API returns Resource Hub Articles', function (): void {
    $randomRecords = random_int(1, 10);

    ResourceHubArticle::factory()->count($randomRecords)->create();

    $softDeleteResourceHubArticle = ResourceHubArticle::factory()->create();
    $softDeleteResourceHubArticle->delete();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['resource_hub_articles'])->toBe($randomRecords);
});

it('checks the API returns Resource Hub Articles Grouped by Category', function (): void {
    $categoryA = ResourceHubCategory::factory()->create(['name' => 'Category A']);
    $categoryB = ResourceHubCategory::factory()->create(['name' => 'Category B']);

    ResourceHubArticle::factory()->count(2)->create([
        'category_id' => $categoryA->id,
    ]);

    ResourceHubArticle::factory()->count(3)->create([
        'category_id' => $categoryB->id,
    ]);

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['resource_hub_articles_by_category'])->toBeArray();
    expect($data['resource_hub_articles_by_category']['Category A'])->toBe(2);
    expect($data['resource_hub_articles_by_category']['Category B'])->toBe(3);
});

it('checks the API returns Events Created', function (): void {
    $randomRecords = random_int(1, 10);

    Event::factory()->count($randomRecords)->create();

    $softDeleteEvent = Event::factory()->create();
    $softDeleteEvent->delete();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['events_created'])->toBe($randomRecords);
});

it('checks the API returns Group Appointments', function (): void {
    $randomRecords = random_int(1, 10);

    BookingGroupAppointment::factory()->count($randomRecords)->create();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['group_appointments'])->toBe($randomRecords);
});

it('checks the API returns Personal Appointments', function (): void {
    $randomRecords = random_int(1, 10);

    $mockDriver = Mockery::mock(CalendarInterface::class);
    /** @phpstan-ignore method.notFound */
    $mockDriver->shouldReceive('createEvent')->andReturnUsing(function (CalendarEvent $event): void {
        $event->updateQuietly([
            'provider_id' => 'mock-provider-id',
            'provider_uid' => 'mock-provider-uid',
        ]);
    });
    $mockDriver->shouldReceive('updateEvent')->andReturn(null);
    $mockDriver->shouldReceive('deleteEvent')->andReturn(null);

    $mockManager = Mockery::mock(CalendarManager::class, function (MockInterface $mock) use ($mockDriver): void {
        $mock->shouldReceive('driver')->andReturn($mockDriver);
    });

    app()->instance(CalendarManager::class, $mockManager);

    $user = User::factory()->create();
    $calendar = Calendar::factory()->for($user)->create();

    actingAs($user);

    CalendarEvent::factory()->count($randomRecords)->create([
        'calendar_id' => $calendar->id,
    ]);

    CalendarEvent::factory()->create([
        'calendar_id' => $calendar->id,
    ]);

    $otherUser = User::factory()->create();
    $otherCalendar = Calendar::factory()->for($otherUser)->create();

    CalendarEvent::factory()->create([
        'calendar_id' => $otherCalendar->id,
    ]);

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['personal_appointments'])->toBe($randomRecords + 2);
});

it('checks the API returns Forms Created', function (): void {
    $randomRecords = random_int(1, 10);

    Form::factory()->count($randomRecords)->create();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['forms_created'])->toBe($randomRecords);
});

it('checks the API returns Forms Submitted', function (): void {
    $randomRecords = random_int(1, 10);

    FormSubmission::factory()->count($randomRecords)->create();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['forms_submitted'])->toBe($randomRecords);
});

it('checks the API returns Forms Submitted By Month', function (): void {
    FormSubmission::factory()
        ->count(2)
        ->state(['submitted_at' => CarbonImmutable::parse('2026-01-10 10:00:00')])
        ->create();

    FormSubmission::factory()
        ->count(3)
        ->state(['submitted_at' => CarbonImmutable::parse('2026-02-15 10:00:00')])
        ->create();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['forms_submitted_by_month'])
        ->toContain([
            'month' => '2026-01',
            'count' => 2,
            'label' => '2026, January',
        ])
        ->toContain([
            'month' => '2026-02',
            'count' => 3,
            'label' => '2026, February',
        ]);
});

it('checks the API returns Applications Submitted By Month', function (): void {
    seed(ApplicationSubmissionStateSeeder::class);

    ApplicationSubmission::factory()
        ->count(2)
        ->state(['created_at' => CarbonImmutable::parse('2026-03-10 10:00:00')])
        ->create();

    ApplicationSubmission::factory()
        ->count(3)
        ->state(['created_at' => CarbonImmutable::parse('2026-04-15 10:00:00')])
        ->create();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['applications_submitted_by_month'])
        ->toContain([
            'month' => '2026-03',
            'count' => 2,
            'label' => '2026, March',
        ])
        ->toContain([
            'month' => '2026-04',
            'count' => 3,
            'label' => '2026, April',
        ]);
});

it('checks the API returns Surveys Created', function (): void {
    $randomRecords = random_int(1, 10);

    $totalRecords = $randomRecords + (Survey::count());

    Survey::factory()->count($randomRecords)->create();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['surveys_created'])->toBe($totalRecords);
});

it('checks the API returns Surveys Submitted', function (): void {
    $randomRecords = random_int(1, 10);

    SurveySubmission::factory()->count($randomRecords)->create();

    $response = get(route('utilization-metrics'));

    $data = $response->json('data');

    $response->assertStatus(200);

    expect($data['surveys_submitted'])->toBe($randomRecords);
});
