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

use AdvisingApp\Engagement\Filament\Pages\ViewEngagement;
use AdvisingApp\Engagement\Models\Engagement;
use AdvisingApp\Engagement\Settings\EngagementSettings;
use AdvisingApp\IntegrationTwilio\Settings\TwilioSettings;
use AdvisingApp\Notification\Enums\EmailMessageEventType;
use AdvisingApp\Notification\Enums\SmsMessageEventType;
use AdvisingApp\Notification\Models\EmailMessage;
use AdvisingApp\Notification\Models\EmailMessageEvent;
use AdvisingApp\Notification\Models\SmsMessage;
use AdvisingApp\Notification\Models\SmsMessageEvent;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Features\EmailAttachmentsFeature;
use App\Models\User;
use App\Settings\NotificationSettings;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\get;
use function Tests\asSuperAdmin;
use function Tests\setUnifiedInboxEnabled;

it('requires the unified inbox feature addon to access', function (): void {
    asSuperAdmin();

    $engagement = Engagement::factory()->create();

    setUnifiedInboxEnabled(false);

    get(ViewEngagement::getUrl([$engagement]))->assertForbidden();

    setUnifiedInboxEnabled(true);

    get(ViewEngagement::getUrl([$engagement]))->assertOk();
});

it('lists email events newest first, breaking ties by id', function (): void {
    asSuperAdmin();
    setUnifiedInboxEnabled(true);

    $engagement = Engagement::factory()->email()->create();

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

    Livewire::test(ViewEngagement::class, [
        'record' => $engagement,
    ])
        ->assertSchemaComponentStateSet('message_events.0.type', 'Delivery', 'infolist')
        ->assertSchemaComponentStateSet('message_events.1.type', 'Send', 'infolist');
});

it('lists SMS events newest first, breaking ties by id', function (): void {
    asSuperAdmin();
    setUnifiedInboxEnabled(true);

    $engagement = Engagement::factory()->sms()->create();

    $message = SmsMessage::factory()->for($engagement, 'related')->create();

    // Inserted in the opposite order to the expected one, so insertion order can't satisfy the test.
    $message->events()->save(SmsMessageEvent::factory()->make([
        'id' => '00000000-0000-4000-8000-000000000000',
        'type' => SmsMessageEventType::Sent,
        'occurred_at' => '2025-03-14 10:15:00',
    ]));
    $message->events()->save(SmsMessageEvent::factory()->make([
        'id' => 'ffffffff-ffff-4fff-bfff-ffffffffffff',
        'type' => SmsMessageEventType::Delivered,
        'occurred_at' => '2025-03-14 10:15:00',
    ]));

    Livewire::test(ViewEngagement::class, [
        'record' => $engagement,
    ])
        ->assertSchemaComponentStateSet('message_events.0.type', 'Delivered', 'infolist')
        ->assertSchemaComponentStateSet('message_events.1.type', 'Sent', 'infolist');
});

describe('email header', function (): void {
    beforeEach(function (): void {
        asSuperAdmin();
        setUnifiedInboxEnabled(true);
        Storage::fake('s3');
    });

    it('displays the email header', function (): void {
        EmailAttachmentsFeature::activate();

        $student = Student::factory()->create();

        $engagement = Engagement::factory()
            ->email()
            ->for(User::factory()->state(['name' => 'Case Manager']))
            ->create([
                'recipient_id' => $student->getKey(),
                'recipient_type' => $student->getMorphClass(),
                'recipient_route' => 'student@example.com',
                'subject' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Welcome to campus']]]]],
                'scheduled_at' => null,
                'dispatched_at' => '2026-03-14 10:15:00',
            ]);

        EmailMessage::factory()->for($engagement, 'related')->create([
            'content' => ['from' => ['address' => 'advising@mail.advising.app', 'name' => 'Advising Office']],
        ]);

        $attachment = $engagement->addMedia(UploadedFile::fake()->createWithContent('Orientation Guide.pdf', 'guide'))
            ->usingFileName('a1b2c3.pdf')
            ->usingName('Orientation Guide')
            ->toMediaCollection('attachments');

        Livewire::test(ViewEngagement::class, [
            'record' => $engagement,
        ])
            ->assertSchemaComponentStateSet('header.from', 'Advising Office <advising@mail.advising.app>', 'infolist')
            ->assertSchemaComponentStateSet('header.created_by', 'Case Manager', 'infolist')
            ->assertSchemaComponentStateSet('header.to', "{$student->display_name} <student@example.com> (Student)", 'infolist')
            ->assertSchemaComponentStateSet('header.subject', 'Welcome to campus', 'infolist')
            ->assertSchemaComponentExists('header', 'infolist', fn (Section $section): bool => $section->getHeading() === 'Email Header')
            ->assertSchemaComponentExists('bodyTab', 'infolist', fn (Tab $tab): bool => $tab->getLabel() === 'Email Body')
            ->assertSchemaComponentExists(
                'header.attachments',
                'infolist',
                fn (TextEntry $entry): bool => ((string) $entry->formatState($attachment)) === '<a href="' . e(route('engagement-attachment-download', ['engagement' => $engagement, 'media' => $attachment])) . '" target="_blank">Orientation Guide.pdf</a>',
            );
    });

    it('dates the email by when it was sent, falling back to when it is scheduled', function (?string $dispatchedAt, ?string $scheduledAt, ?string $expectedDate): void {
        EmailAttachmentsFeature::activate();

        $engagement = Engagement::factory()
            ->email()
            ->create([
                'dispatched_at' => $dispatchedAt,
                'scheduled_at' => $scheduledAt,
            ]);

        Livewire::test(ViewEngagement::class, [
            'record' => $engagement,
        ])
            ->assertSchemaComponentExists(
                'header.date',
                'infolist',
                fn (TextEntry $entry): bool => ($entry->getState()?->toDateTimeString() === $expectedDate)
                    && (filled($expectedDate) || ($entry->getPlaceholder() === 'Not sent')),
            );
    })->with([
        'sent after being scheduled' => ['2026-03-14 10:15:00', '2026-03-13 09:00:00', '2026-03-14 10:15:00'],
        'scheduled and not sent yet' => [null, '2026-03-20 09:00:00', '2026-03-20 09:00:00'],
        'neither sent nor scheduled' => [null, null, null],
    ]);

    it('shows the sender the email would be sent from when none was recorded', function (bool $areDynamicEngagementsEnabled, string $expectedName): void {
        EmailAttachmentsFeature::activate();

        $notificationSettings = app(NotificationSettings::class);
        $notificationSettings->from_name = 'Advising Office';
        $notificationSettings->save();

        $engagementSettings = app(EngagementSettings::class);
        $engagementSettings->are_dynamic_engagements_enabled = $areDynamicEngagementsEnabled;
        $engagementSettings->save();

        $engagement = Engagement::factory()
            ->email()
            ->for(User::factory()->state(['name' => 'Case Manager']))
            ->create();

        Livewire::test(ViewEngagement::class, [
            'record' => $engagement,
        ])
            ->assertSchemaComponentStateSet('header.from', "{$expectedName} <" . config('mail.from.address') . '>', 'infolist');
    })->with([
        'dynamic engagements enabled' => [true, 'Case Manager'],
        'dynamic engagements disabled' => [false, 'Advising Office'],
    ]);

    it('shows "None" when the email has no attachments', function (): void {
        EmailAttachmentsFeature::activate();

        $engagement = Engagement::factory()->email()->create();

        Livewire::test(ViewEngagement::class, [
            'record' => $engagement,
        ])
            ->assertSchemaComponentVisible('header.attachments', 'infolist')
            ->assertSchemaComponentExists(
                'header.attachments',
                'infolist',
                fn (TextEntry $entry): bool => blank($entry->getState()) && ($entry->getPlaceholder() === 'None'),
            );
    });

    it('shows the configured Twilio number for a text message with no recorded sender', function (?array $smsMessageContent): void {
        EmailAttachmentsFeature::activate();

        $twilioSettings = app(TwilioSettings::class);
        $twilioSettings->from_number = '+15555550199';
        $twilioSettings->save();

        $engagement = Engagement::factory()->sms()->create();

        if (! is_null($smsMessageContent)) {
            SmsMessage::factory()->for($engagement, 'related')->create([
                'content' => $smsMessageContent,
            ]);
        }

        Livewire::test(ViewEngagement::class, [
            'record' => $engagement,
        ])
            ->assertSchemaComponentStateSet('header.from', '+15555550199', 'infolist');
    })->with([
        'not sent yet' => [null],
        'sent without a recorded sender' => [['content' => 'Hello']],
        'sent with a blank recorded sender' => [['from' => '']],
    ]);

    it('displays a text message header without a subject or attachments', function (): void {
        EmailAttachmentsFeature::activate();

        $engagement = Engagement::factory()->sms()->create();

        SmsMessage::factory()->for($engagement, 'related')->create([
            'content' => ['from' => '+15555550100'],
        ]);

        Livewire::test(ViewEngagement::class, [
            'record' => $engagement,
        ])
            ->assertSchemaComponentStateSet('header.from', '+15555550100', 'infolist')
            ->assertSchemaComponentHidden('header.subject', 'infolist')
            ->assertSchemaComponentHidden('header.attachments', 'infolist')
            ->assertSchemaComponentExists('header', 'infolist', fn (Section $section): bool => $section->getHeading() === 'Text Message Header')
            ->assertSchemaComponentExists('bodyTab', 'infolist', fn (Tab $tab): bool => $tab->getLabel() === 'Message Body');
    });

    it('keeps the previous layout while the feature is inactive', function (): void {
        EmailAttachmentsFeature::deactivate();

        $engagement = Engagement::factory()->email()->create();

        Livewire::test(ViewEngagement::class, [
            'record' => $engagement,
        ])
            ->assertSchemaComponentDoesNotExist('header.from', 'infolist')
            ->assertSchemaComponentDoesNotExist('header', 'infolist');
    });
});
