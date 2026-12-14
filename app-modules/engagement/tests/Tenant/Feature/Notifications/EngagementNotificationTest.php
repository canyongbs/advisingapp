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

use AdvisingApp\Engagement\Enums\EngagementResponseType;
use AdvisingApp\Engagement\Models\Engagement;
use AdvisingApp\Engagement\Models\EngagementBatch;
use AdvisingApp\Engagement\Models\EngagementResponse;
use AdvisingApp\Engagement\Notifications\EngagementNotification;
use AdvisingApp\Engagement\Settings\EngagementSettings;
use AdvisingApp\IntegrationAwsSesEventHandling\Settings\SesSettings;
use AdvisingApp\IntegrationTwilio\Settings\TwilioSettings;
use AdvisingApp\Notification\Enums\EmailType;
use AdvisingApp\Notification\Enums\SmsMessagingProvider;
use AdvisingApp\Notification\Models\EmailMessage;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Settings\NotificationSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('getEmailType returns the engagement email_type value', function (): void {
    $engagement = Engagement::factory()
        ->forProspect()
        ->email()
        ->create(['email_type' => EmailType::Marketing]);

    $notification = new EngagementNotification($engagement);

    expect($notification->getEmailType())->toBe(EmailType::Marketing);

    $engagement->update(['email_type' => EmailType::Transactional]);
    $engagement->refresh();

    $notification = new EngagementNotification($engagement);

    expect($notification->getEmailType())->toBe(EmailType::Transactional);
});

it('creates an EmailMessage with email_type marketing when engagement is marketing', function (): void {
    $prospect = Prospect::factory()->create();

    $engagement = Engagement::factory()
        ->forProspect()
        ->email()
        ->create([
            'email_type' => EmailType::Marketing,
            'recipient_id' => $prospect->getKey(),
            'recipient_type' => $prospect->getMorphClass(),
        ]);

    $notification = new EngagementNotification($engagement);

    $prospect->notify($notification);

    $emailMessage = EmailMessage::first();

    expect($emailMessage)->not->toBeNull()
        ->and($emailMessage->email_type)->toBe(EmailType::Marketing);
});

it('creates an EmailMessage with email_type transactional when engagement is transactional', function (): void {
    $prospect = Prospect::factory()->create();

    $engagement = Engagement::factory()
        ->forProspect()
        ->email()
        ->create([
            'email_type' => EmailType::Transactional,
            'recipient_id' => $prospect->getKey(),
            'recipient_type' => $prospect->getMorphClass(),
        ]);

    $notification = new EngagementNotification($engagement);

    $prospect->notify($notification);

    $emailMessage = EmailMessage::first();

    expect($emailMessage)->not->toBeNull()
        ->and($emailMessage->email_type)->toBe(EmailType::Transactional);
});

it('attaches the engagement files under their uploaded names', function (): void {
    Storage::fake('s3');

    $engagement = Engagement::factory()
        ->forProspect()
        ->email()
        ->create();

    $engagement->addMedia(UploadedFile::fake()->createWithContent('Quarterly Report.txt', 'Quarterly report'))
        ->usingFileName('a1b2c3.txt')
        ->usingName('Quarterly Report')
        ->toMediaCollection('attachments');

    $engagement->addMedia(UploadedFile::fake()->createWithContent('Agenda.csv', "item,time\nintro,10"))
        ->usingFileName('d4e5f6.csv')
        ->usingName('Agenda')
        ->toMediaCollection('attachments');

    $mailMessage = (new EngagementNotification($engagement->refresh()))->toMail($engagement->recipient);

    expect($mailMessage->rawAttachments)->toHaveCount(2)
        ->and(array_column($mailMessage->rawAttachments, 'name'))->toBe(['Quarterly Report.txt', 'Agenda.csv'])
        ->and(array_column($mailMessage->rawAttachments, 'data'))->toBe(['Quarterly report', "item,time\nintro,10"]);
});

it('attaches the batch files to an engagement sent as part of a batch', function (): void {
    Storage::fake('s3');

    $engagementBatch = EngagementBatch::factory()->create();

    $engagementBatch->addMedia(UploadedFile::fake()->createWithContent('Orientation Guide.pdf', 'guide'))
        ->usingName('Orientation Guide')
        ->toMediaCollection('attachments');

    $engagement = Engagement::factory()
        ->forProspect()
        ->email()
        ->for($engagementBatch)
        ->create();

    $mailMessage = (new EngagementNotification($engagement->refresh()))->toMail($engagement->recipient);

    expect(array_column($mailMessage->rawAttachments, 'name'))->toBe(['Orientation Guide.pdf'])
        ->and(array_column($mailMessage->rawAttachments, 'data'))->toBe(['guide']);
});

it('does not attach files when the engagement has none', function (): void {
    $engagement = Engagement::factory()
        ->forProspect()
        ->email()
        ->create();

    $mailMessage = (new EngagementNotification($engagement))->toMail($engagement->recipient);

    expect($mailMessage->rawAttachments)->toBeEmpty();
});

it('records the engagement user as the sender name when dynamic engagements are enabled', function (): void {
    $engagementSettings = app(EngagementSettings::class);
    $engagementSettings->are_dynamic_engagements_enabled = true;
    $engagementSettings->save();

    $prospect = Prospect::factory()->create();

    $engagement = Engagement::factory()
        ->forProspect()
        ->email()
        ->for(User::factory()->state(['name' => 'Case Manager']))
        ->create([
            'recipient_id' => $prospect->getKey(),
            'recipient_type' => $prospect->getMorphClass(),
        ]);

    $prospect->notify(new EngagementNotification($engagement));

    expect(EmailMessage::sole()->content['from'])->toEqual([
        'address' => config('mail.from.address'),
        'name' => 'Case Manager',
    ]);
});

it('uses the notification settings from name when dynamic engagements are disabled', function (): void {
    $settings = app(NotificationSettings::class);
    $settings->from_name = 'Advising Team';
    $settings->save();

    $engagementSettings = app(EngagementSettings::class);
    $engagementSettings->are_dynamic_engagements_enabled = false;
    $engagementSettings->save();

    $engagement = Engagement::factory()
        ->forProspect()
        ->email()
        ->create();

    $mailMessage = (new EngagementNotification($engagement))->toMail($engagement->recipient);

    expect($mailMessage->from[1])->toBe('Advising Team');
});

it('uses the engagement user as the from name when dynamic engagements are enabled', function (): void {
    $settings = app(NotificationSettings::class);
    $settings->from_name = 'Advising Team';
    $settings->save();

    $engagementSettings = app(EngagementSettings::class);
    $engagementSettings->are_dynamic_engagements_enabled = true;
    $engagementSettings->save();

    $user = User::factory()->create(['name' => 'Case Manager']);

    $engagement = Engagement::factory()
        ->forProspect()
        ->email()
        ->for($user)
        ->create();

    $mailMessage = (new EngagementNotification($engagement))->toMail($engagement->recipient);

    expect($mailMessage->from[1])->toBe('Case Manager')
        ->and($mailMessage->viewData['settings'])->toBe($settings);
});

it('creates a proper Engagement Response for emails when demo mode is turned on', function (): void {
    $tenantConfig = Tenant::current()->config;
    $tenantConfig->mail->isDemoModeEnabled = true;
    Tenant::current()->update([
        'config' => $tenantConfig,
    ]);

    $settings = app(SesSettings::class);
    $settings->is_demo_auto_reply_mode_enabled = true;
    $settings->save();

    $prospect = Prospect::factory()->create();

    $engagement = Engagement::factory()
        ->forProspect()
        ->email()
        ->create();

    $notification = new EngagementNotification($engagement);

    $prospect->notify($notification);

    expect(EngagementResponse::count())->toBe(1);
    expect(EngagementResponse::first()->content)->toBe('Thank you for your message. Will get back to you shortly.');
});

it('creates a proper Engagement Response for SMS when demo mode is turned on', function (string $recipientClass, string $engagementFactoryState): void {
    $settings = app(TwilioSettings::class);
    $settings->is_demo_mode_enabled = true;
    $settings->is_demo_auto_reply_mode_enabled = true;
    $settings->save();

    $recipient = $recipientClass::factory()->create();

    $engagement = Engagement::factory()
        ->{$engagementFactoryState}()
        ->sms()
        ->create([
            'recipient_id' => $recipient->getKey(),
            'recipient_type' => $recipient->getMorphClass(),
        ]);

    $notification = new EngagementNotification($engagement);

    $recipient->notify($notification);

    expect(EngagementResponse::count())->toBe(1);
    expect(EngagementResponse::first()->content)->toBe('Thank you for your message. Will get back to you shortly.');
})->with([
    'prospect' => [Prospect::class, 'forProspect'],
    'student' => [Student::class, 'forStudent'],
]);

it('sends a fake auto-reply Engagement Response back from the recipient when SMS demo mode is turned on with the Telnyx provider', function (string $recipientClass, string $engagementFactoryState): void {
    $settings = app(TwilioSettings::class);
    $settings->provider = SmsMessagingProvider::Telnyx;
    $settings->telnyx_api_key = 'test_api_key';
    $settings->is_demo_mode_enabled = true;
    $settings->is_demo_auto_reply_mode_enabled = true;
    $settings->save();

    $recipient = $recipientClass::factory()->create();

    $engagement = Engagement::factory()
        ->{$engagementFactoryState}()
        ->sms()
        ->create([
            'recipient_id' => $recipient->getKey(),
            'recipient_type' => $recipient->getMorphClass(),
        ]);

    $notification = new EngagementNotification($engagement);

    $recipient->notify($notification);

    expect(EngagementResponse::count())->toBe(1);

    $response = EngagementResponse::first();

    expect($response->type)->toBe(EngagementResponseType::Sms)
        ->and($response->sender_id)->toBe($recipient->getKey())
        ->and($response->sender_type)->toBe($recipient->getMorphClass())
        ->and($response->content)->toBe('Thank you for your message. Will get back to you shortly.');
})->with([
    'prospect' => [Prospect::class, 'forProspect'],
    'student' => [Student::class, 'forStudent'],
]);
