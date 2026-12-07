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
use AdvisingApp\Campaign\Enums\CampaignActionType;
use AdvisingApp\Campaign\Filament\Resources\Campaigns\Pages\CreateCampaign;
use AdvisingApp\Campaign\Filament\Resources\Campaigns\Pages\ViewCampaign;
use AdvisingApp\Campaign\Filament\Resources\Campaigns\RelationManagers\CampaignActionsRelationManager;
use AdvisingApp\Campaign\Models\Campaign;
use AdvisingApp\Campaign\Models\CampaignAction;
use AdvisingApp\Engagement\Actions\CreateEngagement;
use AdvisingApp\Engagement\DataTransferObjects\EngagementCreationData;
use AdvisingApp\Engagement\Filament\Schemas\Components\EngagementAttachmentsInput;
use AdvisingApp\Engagement\Models\EmailTemplate;
use AdvisingApp\Group\Models\Group;
use AdvisingApp\Notification\Enums\NotificationChannel;
use AdvisingApp\StudentDataModel\Models\Student;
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

beforeEach(function (): void {
    asSuperAdmin();

    Storage::fake('s3');
});

it('stores the attachments on an email journey step when a campaign is created', function () use ($tiptapDoc): void {
    EmailAttachmentsFeature::activate();

    $group = Group::factory()->student()->create(['user_id' => auth()->id()]);

    Livewire::test(CreateCampaign::class)
        ->fillForm([
            'name' => 'Orientation Outreach',
            'segment_id' => $group->getKey(),
            'actions' => [
                'step-one' => [
                    'type' => CampaignActionType::BulkEngagementEmail->value,
                    'data' => [
                        'channel' => NotificationChannel::Email->value,
                        'email_type' => 'transactional',
                        'subject' => $tiptapDoc('Welcome'),
                        'body' => $tiptapDoc('See the attached guide.'),
                        'input_type' => 'fixed',
                        'execute_at' => now()->addDay()->toDateTimeString(),
                    ],
                ],
            ],
        ])
        // Uploads are set on their own path first, so the step must exist before its file is added.
        ->fillForm([
            'actions.step-one.data.attachments' => [
                UploadedFile::fake()->createWithContent('Orientation Guide.pdf', 'guide'),
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $action = CampaignAction::sole();

    expect($action->getMedia('attachments')->map(fn (Media $media): string => $media->getDownloadFilename())->all())
        ->toBe(['Orientation Guide.pdf'])
        ->and($action->data)->not->toHaveKey('attachments');
});

it('names the attachments of an email journey step before the campaign is created, for the review step', function () use ($tiptapDoc): void {
    EmailAttachmentsFeature::activate();

    $group = Group::factory()->student()->create(['user_id' => auth()->id()]);

    Livewire::test(CreateCampaign::class)
        ->fillForm([
            'name' => 'Orientation Outreach',
            'segment_id' => $group->getKey(),
            'actions' => [
                'step-one' => [
                    'type' => CampaignActionType::BulkEngagementEmail->value,
                    'data' => [
                        'channel' => NotificationChannel::Email->value,
                        'email_type' => 'transactional',
                        'subject' => $tiptapDoc('Welcome'),
                        'body' => $tiptapDoc('See the attached guide.'),
                        'input_type' => 'fixed',
                        'execute_at' => now()->addDay()->toDateTimeString(),
                    ],
                ],
            ],
        ])
        ->fillForm([
            'actions.step-one.data.attachments' => [
                UploadedFile::fake()->createWithContent('Orientation Guide.pdf', 'guide'),
                UploadedFile::fake()->createWithContent('Campus Map.png', 'map'),
            ],
        ])
        ->assertSchemaComponentExists(
            'actions.step-one.data.attachments',
            checkComponentUsing: fn (EngagementAttachmentsInput $component): bool => $component->getFileNames() === ['Orientation Guide.pdf', 'Campus Map.png'],
        );
});

it('copies the attachments of a loaded email template to an email journey step once', function () use ($tiptapDoc): void {
    EmailAttachmentsFeature::activate();

    $group = Group::factory()->student()->create(['user_id' => auth()->id()]);

    $template = EmailTemplate::factory()->create();

    $templateAttachment = $template->addMedia(UploadedFile::fake()->createWithContent('Orientation Guide.pdf', 'guide'))
        ->usingName('Orientation Guide')
        ->toMediaCollection('attachments');

    Livewire::test(CreateCampaign::class)
        ->fillForm([
            'name' => 'Orientation Outreach',
            'segment_id' => $group->getKey(),
            'actions' => [
                'step-one' => [
                    'type' => CampaignActionType::BulkEngagementEmail->value,
                    'data' => [
                        'channel' => NotificationChannel::Email->value,
                        'email_type' => 'transactional',
                        'subject' => $tiptapDoc('Welcome'),
                        'body' => $tiptapDoc('See the attached guide.'),
                        'input_type' => 'fixed',
                        'execute_at' => now()->addDay()->toDateTimeString(),
                    ],
                ],
            ],
        ])
        ->fillForm([
            'actions.step-one.data.attachments' => [
                $templateAttachment->uuid => $templateAttachment->uuid,
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $action = CampaignAction::sole();

    expect($action->getMedia('attachments')->map(fn (Media $media): string => $media->getDownloadFilename())->all())
        ->toBe(['Orientation Guide.pdf'])
        ->and($template->refresh()->getMedia('attachments')->pluck('uuid')->all())->toBe([$templateAttachment->uuid]);
});

it('adds attachments to an email journey step when it is edited', function () use ($tiptapDoc): void {
    EmailAttachmentsFeature::activate();

    $campaign = Campaign::factory()
        ->for(User::factory()->licensed(LicenseType::cases()), 'createdBy')
        ->create();

    $action = CampaignAction::factory()
        ->for($campaign, 'campaign')
        ->create([
            'type' => CampaignActionType::BulkEngagementEmail,
            'execute_at' => now()->addDay(),
            'data' => [
                'channel' => NotificationChannel::Email->value,
                'email_type' => 'transactional',
                'subject' => $tiptapDoc('Welcome'),
                'body' => $tiptapDoc('See the attached guide.'),
            ],
        ]);

    Livewire::test(CampaignActionsRelationManager::class, [
        'ownerRecord' => $campaign,
        'pageClass' => ViewCampaign::class,
    ])
        ->mountAction(TestAction::make('edit')->table($action))
        ->fillForm([
            'data.attachments' => [
                UploadedFile::fake()->createWithContent('Orientation Guide.pdf', 'guide'),
            ],
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($action->refresh()->getMedia('attachments')->map(fn (Media $media): string => $media->getDownloadFilename())->all())
        ->toBe(['Orientation Guide.pdf']);
});

it('counts the saved attachments of an email journey step towards the 25 MB total when it is edited', function () use ($tiptapDoc): void {
    EmailAttachmentsFeature::activate();

    $campaign = Campaign::factory()
        ->for(User::factory()->licensed(LicenseType::cases()), 'createdBy')
        ->create();

    $action = CampaignAction::factory()
        ->for($campaign, 'campaign')
        ->create([
            'type' => CampaignActionType::BulkEngagementEmail,
            'execute_at' => now()->addDay(),
            'data' => [
                'channel' => NotificationChannel::Email->value,
                'email_type' => 'transactional',
                'subject' => $tiptapDoc('Welcome'),
                'body' => $tiptapDoc('See the attached guide.'),
            ],
        ]);

    $savedAttachment = $action->addMedia(UploadedFile::fake()->createWithContent('First.txt', 'first'))
        ->toMediaCollection('attachments');

    $savedAttachment->update(['size' => 13 * 1024 * 1024]);

    Livewire::test(CampaignActionsRelationManager::class, [
        'ownerRecord' => $campaign,
        'pageClass' => ViewCampaign::class,
    ])
        ->mountAction(TestAction::make('edit')->table($action))
        ->fillForm([
            'data.attachments' => [
                $savedAttachment->uuid => $savedAttachment->uuid,
                UploadedFile::fake()->create('Second.pdf', 13 * 1024, 'application/pdf'),
            ],
        ])
        ->callMountedAction()
        ->assertHasFormErrors(['data.attachments']);

    expect($action->refresh()->getMedia('attachments')->pluck('uuid')->all())->toBe([$savedAttachment->uuid]);
});

it('ignores a submitted attachment that is not a valid UUID when an email journey step is edited', function () use ($tiptapDoc): void {
    EmailAttachmentsFeature::activate();

    $campaign = Campaign::factory()
        ->for(User::factory()->licensed(LicenseType::cases()), 'createdBy')
        ->create();

    $action = CampaignAction::factory()
        ->for($campaign, 'campaign')
        ->create([
            'type' => CampaignActionType::BulkEngagementEmail,
            'execute_at' => now()->addDay(),
            'data' => [
                'channel' => NotificationChannel::Email->value,
                'email_type' => 'transactional',
                'subject' => $tiptapDoc('Welcome'),
                'body' => $tiptapDoc('See the attached guide.'),
            ],
        ]);

    Livewire::test(CampaignActionsRelationManager::class, [
        'ownerRecord' => $campaign,
        'pageClass' => ViewCampaign::class,
    ])
        ->mountAction(TestAction::make('edit')->table($action))
        ->fillForm([
            'data.attachments' => [
                'not-a-uuid' => 'not-a-uuid',
            ],
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($action->refresh()->getMedia('attachments'))->toBeEmpty();
});

it('keeps a file removed from an email journey step for the emails already sent with it', function () use ($tiptapDoc): void {
    EmailAttachmentsFeature::activate();
    Notification::fake();

    $user = User::factory()->licensed(LicenseType::cases())->create();

    $campaign = Campaign::factory()
        ->for($user, 'createdBy')
        ->create();

    $action = CampaignAction::factory()
        ->for($campaign, 'campaign')
        ->create([
            'type' => CampaignActionType::BulkEngagementEmail,
            'execute_at' => now()->addDay(),
            'data' => [
                'channel' => NotificationChannel::Email->value,
                'email_type' => 'transactional',
                'subject' => $tiptapDoc('Welcome'),
                'body' => $tiptapDoc('See the attached guide.'),
            ],
        ]);

    $sentAttachment = $action->addMedia(UploadedFile::fake()->createWithContent('Orientation Guide.pdf', 'guide'))
        ->usingName('Orientation Guide')
        ->toMediaCollection('attachments');

    $engagement = app(CreateEngagement::class)->execute(new EngagementCreationData(
        user: $user,
        recipient: Student::factory()->create(),
        channel: NotificationChannel::Email,
        subject: $tiptapDoc('Welcome'),
        body: $tiptapDoc('See the attached guide.'),
        source: $action,
    ));

    Livewire::test(CampaignActionsRelationManager::class, [
        'ownerRecord' => $campaign,
        'pageClass' => ViewCampaign::class,
    ])
        ->mountAction(TestAction::make('edit')->table($action))
        ->fillForm([
            'data.attachments' => [
                UploadedFile::fake()->createWithContent('Campus Map.pdf', 'map'),
            ],
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($action->refresh()->getMedia('attachments')->map(fn (Media $media): string => $media->getDownloadFilename())->all())
        ->toBe(['Campus Map.pdf'])
        ->and($engagement->refresh()->getAttachments()->pluck('uuid')->all())->toBe([$sentAttachment->uuid])
        ->and($sentAttachment->refresh()->collection_name)->toBe('sent_attachments');
});

it('deletes a file removed from an email journey step when no email was sent with it', function () use ($tiptapDoc): void {
    EmailAttachmentsFeature::activate();

    $campaign = Campaign::factory()
        ->for(User::factory()->licensed(LicenseType::cases()), 'createdBy')
        ->create();

    $action = CampaignAction::factory()
        ->for($campaign, 'campaign')
        ->create([
            'type' => CampaignActionType::BulkEngagementEmail,
            'execute_at' => now()->addDay(),
            'data' => [
                'channel' => NotificationChannel::Email->value,
                'email_type' => 'transactional',
                'subject' => $tiptapDoc('Welcome'),
                'body' => $tiptapDoc('See the attached guide.'),
            ],
        ]);

    $unsentAttachment = $action->addMedia(UploadedFile::fake()->createWithContent('Orientation Guide.pdf', 'guide'))
        ->toMediaCollection('attachments');

    Livewire::test(CampaignActionsRelationManager::class, [
        'ownerRecord' => $campaign,
        'pageClass' => ViewCampaign::class,
    ])
        ->mountAction(TestAction::make('edit')->table($action))
        ->fillForm([
            'data.attachments' => [],
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(Media::query()->whereKey($unsentAttachment->getKey())->exists())->toBeFalse();
});

it('hides the attachments on an email journey step while the feature is inactive', function () use ($tiptapDoc): void {
    EmailAttachmentsFeature::deactivate();

    $campaign = Campaign::factory()
        ->for(User::factory()->licensed(LicenseType::cases()), 'createdBy')
        ->create();

    $action = CampaignAction::factory()
        ->for($campaign, 'campaign')
        ->create([
            'type' => CampaignActionType::BulkEngagementEmail,
            'execute_at' => now()->addDay(),
            'data' => [
                'channel' => NotificationChannel::Email->value,
                'email_type' => 'transactional',
                'subject' => $tiptapDoc('Welcome'),
                'body' => $tiptapDoc('See the attached guide.'),
            ],
        ]);

    Livewire::test(CampaignActionsRelationManager::class, [
        'ownerRecord' => $campaign,
        'pageClass' => ViewCampaign::class,
    ])
        ->mountAction(TestAction::make('edit')->table($action))
        ->assertSchemaComponentHidden('data.attachments');
});
