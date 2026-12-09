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

use AdvisingApp\Engagement\Models\Engagement;
use AdvisingApp\Engagement\Notifications\EngagementNotification;
use AdvisingApp\Notification\Enums\EmailType;
use AdvisingApp\Notification\Enums\NotificationChannel;
use AdvisingApp\StudentDataModel\Models\Student;
use AdvisingApp\Workflow\Jobs\EngagementEmailWorkflowActionJob;
use AdvisingApp\Workflow\Models\WorkflowEngagementEmailDetails;
use AdvisingApp\Workflow\Models\WorkflowRun;
use AdvisingApp\Workflow\Models\WorkflowRunStep;
use AdvisingApp\Workflow\Models\WorkflowTrigger;
use App\Features\EmailAttachmentsFeature;
use App\Models\Media;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Notification::fake();
});

it('executes email workflow step successfully', function (): void {
    $user = User::factory()->create();
    $student = Student::factory()->create();

    $workflowTrigger = WorkflowTrigger::factory()->create([
        'created_by_type' => $user->getMorphClass(),
        'created_by_id' => $user->id,
    ]);

    $workflowRun = WorkflowRun::factory()->create([
        'workflow_trigger_id' => $workflowTrigger->id,
        'related_type' => $student->getMorphClass(),
        'related_id' => $student->getKey(),
    ]);

    $emailDetails = WorkflowEngagementEmailDetails::factory()->create([
        'channel' => NotificationChannel::Email,
        'subject' => [
            'type' => 'doc',
            'content' => [
                [
                    'type' => 'paragraph',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => 'Test Subject',
                        ],
                    ],
                ],
            ],
        ],
        'body' => [
            'type' => 'doc',
            'content' => [
                [
                    'type' => 'paragraph',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => 'Test email body content',
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $workflowRunStep = WorkflowRunStep::factory()->withDetails($emailDetails)->create([
        'workflow_run_id' => $workflowRun->id,
        'execute_at' => now(),
        'delay_minutes' => 0,
        'previous_workflow_run_step_id' => null,
    ]);

    $job = new EngagementEmailWorkflowActionJob($workflowRunStep);
    $job->handle();

    Notification::assertSentTo(
        $student,
        EngagementNotification::class,
        function (EngagementNotification $notification): bool {
            return $notification->engagement->channel === NotificationChannel::Email;
        }
    );

    $workflowRunStep->refresh();
    expect($workflowRunStep->succeeded_at)->not->toBeNull();
});

it('throws exception for non-email channel', function (): void {
    $user = User::factory()->create();
    $student = Student::factory()->create();

    $workflowTrigger = WorkflowTrigger::factory()->create([
        'created_by_type' => $user->getMorphClass(),
        'created_by_id' => $user->id,
    ]);

    $workflowRun = WorkflowRun::factory()->create([
        'workflow_trigger_id' => $workflowTrigger->id,
        'related_type' => $student->getMorphClass(),
        'related_id' => $student->getKey(),
    ]);

    $emailDetails = WorkflowEngagementEmailDetails::factory()->create([
        'channel' => NotificationChannel::Sms,
    ]);

    $workflowRunStep = WorkflowRunStep::factory()->withDetails($emailDetails)->create([
        'workflow_run_id' => $workflowRun->id,
        'execute_at' => now(),
        'delay_minutes' => 5,
        'previous_workflow_run_step_id' => null,
    ]);

    $job = new EngagementEmailWorkflowActionJob($workflowRunStep);

    expect(fn () => $job->handle())
        ->toThrow(Exception::class, 'The notification channel is not email.');
});

it('creates an engagement with the correct email_type from workflow details', function (): void {
    $user = User::factory()->create();
    $student = Student::factory()->create();

    $workflowTrigger = WorkflowTrigger::factory()->create([
        'created_by_type' => $user->getMorphClass(),
        'created_by_id' => $user->id,
    ]);

    $workflowRun = WorkflowRun::factory()->create([
        'workflow_trigger_id' => $workflowTrigger->id,
        'related_type' => $student->getMorphClass(),
        'related_id' => $student->getKey(),
    ]);

    $emailDetails = WorkflowEngagementEmailDetails::factory()->create([
        'channel' => NotificationChannel::Email,
        'email_type' => EmailType::Marketing,
        'subject' => [
            'type' => 'doc',
            'content' => [
                [
                    'type' => 'paragraph',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => 'Marketing Subject',
                        ],
                    ],
                ],
            ],
        ],
        'body' => [
            'type' => 'doc',
            'content' => [
                [
                    'type' => 'paragraph',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => 'Marketing email body content',
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $workflowRunStep = WorkflowRunStep::factory()->withDetails($emailDetails)->create([
        'workflow_run_id' => $workflowRun->id,
        'execute_at' => now(),
        'delay_minutes' => 0,
        'previous_workflow_run_step_id' => null,
    ]);

    $job = new EngagementEmailWorkflowActionJob($workflowRunStep);
    $job->handle();

    /** @var Engagement $engagement */
    $engagement = Engagement::query()->first();

    expect($engagement)->not->toBeNull()
        ->and($engagement->email_type)->toBe(EmailType::Marketing);

    Notification::assertSentTo(
        $student,
        EngagementNotification::class,
    );
});

it('sends the workflow step attachments with the email, including after the step is deleted', function (): void {
    EmailAttachmentsFeature::activate();
    Storage::fake('s3');

    $student = Student::factory()->create();

    $workflowRun = WorkflowRun::factory()->create([
        'workflow_trigger_id' => WorkflowTrigger::factory(),
        'related_type' => $student->getMorphClass(),
        'related_id' => $student->getKey(),
    ]);

    $emailDetails = WorkflowEngagementEmailDetails::factory()->create([
        'channel' => NotificationChannel::Email,
    ]);

    $emailDetails->addMedia(UploadedFile::fake()->createWithContent('Orientation Guide.pdf', 'guide'))
        ->usingName('Orientation Guide')
        ->toMediaCollection('attachments');

    $workflowRunStep = WorkflowRunStep::factory()->withDetails($emailDetails)->create([
        'workflow_run_id' => $workflowRun->getKey(),
        'execute_at' => now(),
        'delay_minutes' => 0,
        'previous_workflow_run_step_id' => null,
    ]);

    (new EngagementEmailWorkflowActionJob($workflowRunStep))->handle();

    $engagement = Engagement::query()->sole();

    $mailMessage = (new EngagementNotification($engagement))->toMail($student);

    expect(array_column($mailMessage->rawAttachments, 'name'))->toBe(['Orientation Guide.pdf'])
        ->and(array_column($mailMessage->rawAttachments, 'data'))->toBe(['guide'])
        ->and($engagement->getMedia('attachments'))->toBeEmpty();

    $emailDetails->delete();

    expect($engagement->refresh()->getAttachments()->map(fn (Media $media): string => $media->getDownloadFilename())->all())
        ->toBe(['Orientation Guide.pdf']);
});
