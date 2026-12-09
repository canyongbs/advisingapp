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

use AdvisingApp\Engagement\Actions\CreateEngagement;
use AdvisingApp\Engagement\DataTransferObjects\EngagementCreationData;
use AdvisingApp\Notification\Enums\NotificationChannel;
use AdvisingApp\StudentDataModel\Models\Student;
use AdvisingApp\Workflow\Filament\Resources\Workflows\Pages\EditWorkflow;
use AdvisingApp\Workflow\Filament\Resources\Workflows\RelationManagers\WorkflowStepsRelationManager;
use AdvisingApp\Workflow\Models\Workflow;
use AdvisingApp\Workflow\Models\WorkflowEngagementEmailDetails;
use AdvisingApp\Workflow\Models\WorkflowStep;
use App\Features\EmailAttachmentsFeature;
use App\Models\Media;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Tests\asSuperAdmin;

$tiptapDoc = fn (string $text): array => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];

$createEmailStep = function (Workflow $workflow) use ($tiptapDoc): WorkflowStep {
    $details = WorkflowEngagementEmailDetails::factory()->create([
        'channel' => NotificationChannel::Email,
        'subject' => $tiptapDoc('Welcome'),
        'body' => $tiptapDoc('See the attached guide.'),
    ]);

    $step = new WorkflowStep(['delay_minutes' => 0]);
    $step->workflow()->associate($workflow);
    $step->currentDetails()->associate($details);
    $step->save();

    return $step;
};

beforeEach(function (): void {
    asSuperAdmin();

    Storage::fake('s3');
});

it('stores the attachments on an email workflow step when it is created', function () use ($tiptapDoc): void {
    EmailAttachmentsFeature::activate();

    $workflow = Workflow::factory()->create();

    Livewire::test(WorkflowStepsRelationManager::class, [
        'ownerRecord' => $workflow,
        'pageClass' => EditWorkflow::class,
    ])
        ->mountAction(TestAction::make('create')->table())
        ->fillForm([
            'data' => [
                'step-one' => [
                    'type' => 'workflow_engagement_email_details',
                    'data' => [
                        'channel' => NotificationChannel::Email->value,
                        'email_type' => 'transactional',
                        'subject' => $tiptapDoc('Welcome'),
                        'body' => $tiptapDoc('See the attached guide.'),
                        'days' => 0,
                        'hours' => 0,
                        'minutes' => 0,
                    ],
                ],
            ],
        ])
        // Uploads are set on their own path first, so the step must exist before its file is added.
        ->fillForm([
            'data.step-one.data.attachments' => [
                UploadedFile::fake()->createWithContent('Orientation Guide.pdf', 'guide'),
            ],
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(WorkflowEngagementEmailDetails::sole()->getMedia('attachments')->map(fn (Media $media): string => $media->getDownloadFilename())->all())
        ->toBe(['Orientation Guide.pdf']);
});

it('adds attachments to an email workflow step when it is edited', function () use ($createEmailStep): void {
    EmailAttachmentsFeature::activate();

    $workflow = Workflow::factory()->create();

    $step = $createEmailStep($workflow);

    Livewire::test(WorkflowStepsRelationManager::class, [
        'ownerRecord' => $workflow,
        'pageClass' => EditWorkflow::class,
    ])
        ->mountAction(TestAction::make('edit')->table($step))
        ->fillForm([
            'attachments' => [
                UploadedFile::fake()->createWithContent('Orientation Guide.pdf', 'guide'),
            ],
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $details = $step->refresh()->currentDetails;

    assert($details instanceof WorkflowEngagementEmailDetails);

    expect($details->getMedia('attachments')->map(fn (Media $media): string => $media->getDownloadFilename())->all())
        ->toBe(['Orientation Guide.pdf']);
});

it('keeps the attachments of an email sent by a workflow step when the step attachments change', function () use ($createEmailStep, $tiptapDoc): void {
    EmailAttachmentsFeature::activate();
    Notification::fake();

    $workflow = Workflow::factory()->create();

    $step = $createEmailStep($workflow);

    $details = $step->currentDetails;

    assert($details instanceof WorkflowEngagementEmailDetails);

    $sentAttachment = $details->addMedia(UploadedFile::fake()->createWithContent('Orientation Guide.pdf', 'guide'))
        ->usingName('Orientation Guide')
        ->toMediaCollection('attachments');

    $engagement = app(CreateEngagement::class)->execute(new EngagementCreationData(
        user: User::factory()->create(),
        recipient: Student::factory()->create(),
        channel: NotificationChannel::Email,
        subject: $tiptapDoc('Welcome'),
        body: $tiptapDoc('See the attached guide.'),
        source: $details,
    ));

    Livewire::test(WorkflowStepsRelationManager::class, [
        'ownerRecord' => $workflow,
        'pageClass' => EditWorkflow::class,
    ])
        ->mountAction(TestAction::make('edit')->table($step))
        ->fillForm([
            'attachments' => [
                UploadedFile::fake()->createWithContent('Campus Map.pdf', 'map'),
            ],
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($details->refresh()->getMedia('attachments')->map(fn (Media $media): string => $media->getDownloadFilename())->all())
        ->toBe(['Campus Map.pdf'])
        ->and($engagement->refresh()->getAttachments()->pluck('uuid')->all())->toBe([$sentAttachment->uuid]);
});

it('hides the attachments on an email workflow step while the feature is inactive', function () use ($createEmailStep): void {
    EmailAttachmentsFeature::deactivate();

    $workflow = Workflow::factory()->create();

    $step = $createEmailStep($workflow);

    Livewire::test(WorkflowStepsRelationManager::class, [
        'ownerRecord' => $workflow,
        'pageClass' => EditWorkflow::class,
    ])
        ->mountAction(TestAction::make('edit')->table($step))
        ->assertSchemaComponentHidden('attachments');
});
