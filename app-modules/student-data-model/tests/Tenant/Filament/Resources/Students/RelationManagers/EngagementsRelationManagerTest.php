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
use AdvisingApp\Engagement\Models\EngagementResponse;
use AdvisingApp\Notification\Enums\EmailMessageEventType;
use AdvisingApp\Notification\Enums\NotificationChannel;
use AdvisingApp\Notification\Models\EmailMessage;
use AdvisingApp\Notification\Models\EmailMessageEvent;
use AdvisingApp\Prospect\Filament\Resources\Prospects\Pages\ViewProspect;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\StudentDataModel\Filament\Resources\Students\Pages\ViewStudent;
use AdvisingApp\StudentDataModel\Filament\Resources\Students\RelationManagers\EngagementsRelationManager;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Features\EmailAttachmentsFeature;
use Filament\Actions\Testing\TestAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

// The Messages tab is powered by a single relation manager shared by the student and
// prospect profiles, so every case below runs against both owners.

$createMessagesTabOwner = function (string $ownerType): Student | Prospect {
    return match ($ownerType) {
        Student::class => Student::factory()->create(),
        Prospect::class => Prospect::factory()->create(),
        default => throw new Exception("Unsupported messages tab owner type [{$ownerType}]."),
    };
};

$actingAsUserWithMessagesTabAccess = function (Student | Prospect $owner): void {
    actingAs(user(
        licenses: $owner::getLicenseType(),
        permissions: [
            $owner instanceof Student ? 'student.view-any' : 'prospect.view-any',
            $owner instanceof Student ? 'student.*.view' : 'prospect.*.view',
            'engagement.view-any',
            'engagement_response.view-any',
        ],
    ));
};

dataset('messages tab owners', [
    'student' => [Student::class, ViewStudent::class],
    'prospect' => [Prospect::class, ViewProspect::class],
]);

describe('filters', function () use ($createMessagesTabOwner, $actingAsUserWithMessagesTabAccess): void {
    it('only offers email and text as message types', function (string $ownerType, string $pageClass) use ($createMessagesTabOwner, $actingAsUserWithMessagesTabAccess): void {
        $owner = $createMessagesTabOwner($ownerType);

        $actingAsUserWithMessagesTabAccess($owner);

        Livewire::test(EngagementsRelationManager::class, [
            'ownerRecord' => $owner,
            'pageClass' => $pageClass,
        ])
            ->assertTableFilterExists('type', fn (SelectFilter $filter): bool => $filter->getFormField()->getOptions() === [
                NotificationChannel::Email->value => 'Email',
                NotificationChannel::Sms->value => 'Text',
            ]);
    })->with('messages tab owners');

    it('filters messages by type', function (string $ownerType, string $pageClass) use ($createMessagesTabOwner, $actingAsUserWithMessagesTabAccess): void {
        $owner = $createMessagesTabOwner($ownerType);

        $actingAsUserWithMessagesTabAccess($owner);

        $emailEngagement = Engagement::factory()
            ->email()
            ->create([
                'recipient_id' => $owner->getKey(),
                'recipient_type' => $owner->getMorphClass(),
            ]);

        $smsEngagement = Engagement::factory()
            ->sms()
            ->create([
                'recipient_id' => $owner->getKey(),
                'recipient_type' => $owner->getMorphClass(),
            ]);

        $emailResponse = EngagementResponse::factory()
            ->email()
            ->create([
                'sender_id' => $owner->getKey(),
                'sender_type' => $owner->getMorphClass(),
            ]);

        $smsResponse = EngagementResponse::factory()
            ->sms()
            ->create([
                'sender_id' => $owner->getKey(),
                'sender_type' => $owner->getMorphClass(),
            ]);

        Livewire::test(EngagementsRelationManager::class, [
            'ownerRecord' => $owner,
            'pageClass' => $pageClass,
        ])
            ->filterTable('type', NotificationChannel::Email->value)
            ->assertCanSeeTableRecords([$emailEngagement->timelineRecord, $emailResponse->timelineRecord])
            ->assertCanNotSeeTableRecords([$smsEngagement->timelineRecord, $smsResponse->timelineRecord])
            ->filterTable('type', NotificationChannel::Sms->value)
            ->assertCanSeeTableRecords([$smsEngagement->timelineRecord, $smsResponse->timelineRecord])
            ->assertCanNotSeeTableRecords([$emailEngagement->timelineRecord, $emailResponse->timelineRecord])
            ->removeTableFilter('type')
            ->assertCanSeeTableRecords([
                $emailEngagement->timelineRecord,
                $emailResponse->timelineRecord,
                $smsEngagement->timelineRecord,
                $smsResponse->timelineRecord,
            ]);
    })->with('messages tab owners');

    it('ignores an unsupported message type filter value', function (string $ownerType, string $pageClass) use ($createMessagesTabOwner, $actingAsUserWithMessagesTabAccess): void {
        $owner = $createMessagesTabOwner($ownerType);

        $actingAsUserWithMessagesTabAccess($owner);

        $engagement = Engagement::factory()
            ->email()
            ->create([
                'recipient_id' => $owner->getKey(),
                'recipient_type' => $owner->getMorphClass(),
            ]);

        $response = EngagementResponse::factory()
            ->sms()
            ->create([
                'sender_id' => $owner->getKey(),
                'sender_type' => $owner->getMorphClass(),
            ]);

        Livewire::test(EngagementsRelationManager::class, [
            'ownerRecord' => $owner,
            'pageClass' => $pageClass,
        ])
            ->filterTable('type', NotificationChannel::Database->value)
            ->assertCanSeeTableRecords([$engagement->timelineRecord, $response->timelineRecord]);
    })->with('messages tab owners');

    it('filters messages by direction', function (string $ownerType, string $pageClass) use ($createMessagesTabOwner, $actingAsUserWithMessagesTabAccess): void {
        $owner = $createMessagesTabOwner($ownerType);

        $actingAsUserWithMessagesTabAccess($owner);

        $engagement = Engagement::factory()
            ->email()
            ->create([
                'recipient_id' => $owner->getKey(),
                'recipient_type' => $owner->getMorphClass(),
            ]);

        $response = EngagementResponse::factory()
            ->sms()
            ->create([
                'sender_id' => $owner->getKey(),
                'sender_type' => $owner->getMorphClass(),
            ]);

        Livewire::test(EngagementsRelationManager::class, [
            'ownerRecord' => $owner,
            'pageClass' => $pageClass,
        ])
            ->filterTable('direction', Engagement::class)
            ->assertCanSeeTableRecords([$engagement->timelineRecord])
            ->assertCanNotSeeTableRecords([$response->timelineRecord])
            ->filterTable('direction', EngagementResponse::class)
            ->assertCanSeeTableRecords([$response->timelineRecord])
            ->assertCanNotSeeTableRecords([$engagement->timelineRecord])
            ->removeTableFilter('direction')
            ->assertCanSeeTableRecords([$engagement->timelineRecord, $response->timelineRecord]);
    })->with('messages tab owners');
});

it('lists message events newest first, breaking ties by id', function (string $ownerType, string $pageClass) use ($createMessagesTabOwner, $actingAsUserWithMessagesTabAccess): void {
    $owner = $createMessagesTabOwner($ownerType);

    $actingAsUserWithMessagesTabAccess($owner);

    $engagement = Engagement::factory()
        ->email()
        ->create([
            'recipient_id' => $owner->getKey(),
            'recipient_type' => $owner->getMorphClass(),
        ]);

    $message = EmailMessage::factory()->for($engagement, 'related')->create();

    // Inserted in the opposite order to the expected one, so insertion order can't satisfy the test.
    $message->events()->save(EmailMessageEvent::factory()->make([
        'id' => '00000000-0000-4000-8000-000000000000',
        'type' => EmailMessageEventType::Send,
        'occurred_at' => '2025-03-14 10:15:00',
    ]));
    $message->events()->save(EmailMessageEvent::factory()->make([
        'id' => 'ffffffff-ffff-4fff-bfff-ffffffffffff',
        'type' => EmailMessageEventType::Delivery,
        'occurred_at' => '2025-03-14 10:15:00',
    ]));

    Livewire::test(EngagementsRelationManager::class, [
        'ownerRecord' => $owner,
        'pageClass' => $pageClass,
    ])
        ->mountTableAction(ViewAction::class, $engagement->timelineRecord)
        ->assertSchemaComponentStateSet('message_events.0.type', 'Delivery', 'mountedActionSchema0')
        ->assertSchemaComponentStateSet('message_events.1.type', 'Send', 'mountedActionSchema0');
})->with('messages tab owners');

it('displays the email header in the message slide-over', function (string $ownerType, string $pageClass) use ($createMessagesTabOwner, $actingAsUserWithMessagesTabAccess): void {
    EmailAttachmentsFeature::activate();

    Storage::fake('s3');

    $owner = $createMessagesTabOwner($ownerType);

    $actingAsUserWithMessagesTabAccess($owner);

    $engagement = Engagement::factory()
        ->email()
        ->create([
            'recipient_id' => $owner->getKey(),
            'recipient_type' => $owner->getMorphClass(),
            'recipient_route' => 'recipient@example.com',
        ]);

    EmailMessage::factory()->for($engagement, 'related')->create([
        'content' => ['from' => ['address' => 'advising@mail.advising.app', 'name' => 'Advising Office']],
    ]);

    $engagement->addMedia(UploadedFile::fake()->createWithContent('Orientation Guide.pdf', 'guide'))
        ->usingFileName('a1b2c3.pdf')
        ->usingName('Orientation Guide')
        ->toMediaCollection('attachments');

    $label = Str::ucfirst($owner::getLabel());

    Livewire::test(EngagementsRelationManager::class, [
        'ownerRecord' => $owner,
        'pageClass' => $pageClass,
    ])
        ->mountAction(TestAction::make(ViewAction::class)->table($engagement->timelineRecord))
        ->assertSchemaComponentStateSet('header.from', 'Advising Office <advising@mail.advising.app>', 'mountedActionSchema0')
        ->assertSchemaComponentStateSet('header.created_by', $engagement->user->name, 'mountedActionSchema0')
        ->assertSchemaComponentStateSet('header.to', "{$owner->display_name} <recipient@example.com> ({$label})", 'mountedActionSchema0')
        ->assertSchemaComponentStateSet('header.attachments', $engagement->getAttachments()->all(), 'mountedActionSchema0')
        ->assertSchemaComponentVisible('header.subject', 'mountedActionSchema0');
})->with('messages tab owners');
