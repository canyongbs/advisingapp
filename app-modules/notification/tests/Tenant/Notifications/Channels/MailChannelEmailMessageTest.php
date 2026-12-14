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

use AdvisingApp\Notification\Enums\EmailMessageEventType;
use AdvisingApp\Notification\Enums\EmailType;
use AdvisingApp\Notification\Models\EmailMessage;
use AdvisingApp\Notification\Tests\Fixtures\TestEmailNotification;
use AdvisingApp\Notification\Tests\Fixtures\TestMarketingNotification;
use AdvisingApp\Notification\Tests\Fixtures\TestSystemNotification;
use AdvisingApp\Notification\Tests\Fixtures\TestTransactionalNotification;
use AdvisingApp\Prospect\Models\Prospect;
use App\Models\Tenant;
use App\Models\User;
use App\Settings\NotificationSettings;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Mime\Address;

it('will create an EmailMessage for the notification', function (): void {
    $notifiable = User::factory()->create();

    $notification = new TestEmailNotification();

    $notifiable->notify($notification);

    $emailMessages = EmailMessage::all();

    expect($emailMessages->count())->toBe(1);
    expect($emailMessages->first()->notification_class)->toBe(TestEmailNotification::class);
});

it('will not send emails in demo mode and record a BlockedByDemoMode event', function (): void {
    $user = User::factory()->create();

    $tenantConfig = Tenant::current()->config;
    $tenantConfig->mail->isDemoModeEnabled = true;
    Tenant::current()->update([
        'config' => $tenantConfig,
    ]);

    $notification = new TestEmailNotification();
    $user->notify($notification);

    $emailMessages = EmailMessage::query()
        ->with('events')
        ->get();

    expect($emailMessages->count())->toBe(1);
    expect($emailMessages->first()->events->count())->toBe(1);
    expect($emailMessages->first()->events->first()->type)->toBe(EmailMessageEventType::BlockedByDemoMode);
});

it('will send system notifications in demo mode', function (): void {
    $user = User::factory()->create();

    $tenantConfig = Tenant::current()->config;
    $tenantConfig->mail->isDemoModeEnabled = true;
    $tenantConfig->mail->isExcludingSystemNotificationsFromDemoMode = true;
    Tenant::current()->update([
        'config' => $tenantConfig,
    ]);

    $notification = new TestSystemNotification();
    $user->notify($notification);

    $emailMessages = EmailMessage::query()
        ->with('events')
        ->get();

    expect($emailMessages->count())->toBe(1);
    expect($emailMessages->first()->events->count())->toBe(1);
    expect($emailMessages->first()->events->first()->type)->toBe(EmailMessageEventType::Dispatched);
});

it('will not send system notifications in demo mode when system notifications are not excluded', function (): void {
    $user = User::factory()->create();

    $tenantConfig = Tenant::current()->config;
    $tenantConfig->mail->isDemoModeEnabled = true;
    $tenantConfig->mail->isExcludingSystemNotificationsFromDemoMode = false;
    Tenant::current()->update([
        'config' => $tenantConfig,
    ]);

    $notification = new TestSystemNotification();
    $user->notify($notification);

    $emailMessages = EmailMessage::query()
        ->with('events')
        ->get();

    expect($emailMessages->count())->toBe(1);
    expect($emailMessages->first()->events->count())->toBe(1);
    expect($emailMessages->first()->events->first()->type)->toBe(EmailMessageEventType::BlockedByDemoMode);
});

it('sets email_type to marketing when notification implements HasEmailType returning Marketing', function (): void {
    $notifiable = Prospect::factory()->create();

    $notification = new TestMarketingNotification();

    $notifiable->notify($notification);

    $emailMessage = EmailMessage::first();

    expect($emailMessage)->not->toBeNull()
        ->and($emailMessage->email_type)->toBe(EmailType::Marketing);
});

it('sets email_type to transactional when notification implements HasEmailType returning Transactional', function (): void {
    $notifiable = Prospect::factory()->create();

    $notification = new TestTransactionalNotification();

    $notifiable->notify($notification);

    $emailMessage = EmailMessage::first();

    expect($emailMessage)->not->toBeNull()
        ->and($emailMessage->email_type)->toBe(EmailType::Transactional);
});

it('defaults email_type to transactional when notification does not implement HasEmailType', function (): void {
    $notifiable = User::factory()->create();

    $notification = new TestEmailNotification();

    $notifiable->notify($notification);

    $emailMessage = EmailMessage::first();

    expect($emailMessage)->not->toBeNull()
        ->and($emailMessage->email_type)->toBe(EmailType::Transactional);
});

it('includes unsubscribeUrl in viewData for marketing email', function (): void {
    Event::fake(MessageSent::class);

    $notifiable = Prospect::factory()->create();

    $notification = new TestMarketingNotification();

    $notifiable->notify($notification);

    Event::assertDispatched(function (MessageSent $event): bool {
        $htmlBody = $event->message->getHtmlBody();

        return str_contains($htmlBody, 'Unsubscribe')
            && str_contains($htmlBody, '/unsubscribe');
    });
});

it('does not include unsubscribeUrl in viewData for transactional email', function (): void {
    Event::fake(MessageSent::class);

    $notifiable = Prospect::factory()->create();

    $notification = new TestTransactionalNotification();

    $notifiable->notify($notification);

    Event::assertDispatched(function (MessageSent $event): bool {
        $htmlBody = $event->message->getHtmlBody();

        return ! str_contains($htmlBody, '/unsubscribe');
    });
});

it('records the sender the email was sent from', function (?string $fromName): void {
    $settings = app(NotificationSettings::class);
    $settings->from_name = $fromName;
    $settings->save();

    $notifiable = User::factory()->create();

    Event::fake(MessageSent::class);

    $notifiable->notify(new TestEmailNotification());

    $sentFrom = null;

    Event::assertDispatched(function (MessageSent $event) use (&$sentFrom): bool {
        $sentFrom = $event->message->getFrom()[0];

        return true;
    });

    assert($sentFrom instanceof Address);

    expect(EmailMessage::sole()->content['from'])->toEqual([
        'address' => $sentFrom->getAddress(),
        'name' => $sentFrom->getName(),
    ])
        ->and($sentFrom->getAddress())->toBe(config('mail.from.address'))
        ->and($sentFrom->getName())->toBe($fromName ?? config('mail.from.name'));
})->with([
    'notification settings from name' => ['Advising Team'],
    'tenant from name' => [null],
]);
