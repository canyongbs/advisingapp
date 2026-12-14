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

use AdvisingApp\IntegrationAwsSesEventHandling\Settings\SesSettings;
use AdvisingApp\Notification\Models\EmailMessage;
use AdvisingApp\Notification\Notifications\Messages\MailMessage;
use App\Models\Tenant;
use App\Models\User;
use Aws\MockHandler;
use Aws\Result;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

it('Does not send the message if configuration_set is set in settings but is not present in mail', function (): void {
    Event::fake(MessageSent::class);

    $configurationSet = 'test';

    $settings = app(SesSettings::class);
    $settings->configuration_set = $configurationSet;
    $settings->save();

    Mail::raw(
        'Hello, welcome to Laravel!',
        fn ($message) => $message->to('test@test.com')->subject('Test')
    );

    Event::assertNotDispatched(
        fn (MessageSent $event): bool => $event->message->getHeaders()->get('X-SES-CONFIGURATION-SET')->getBody() === $configurationSet
    );
})->expectExceptionMessage('The X-SES-CONFIGURATION-SET and X-SES-MESSAGE-TAGS headers were not set, please check your configuration.');

it('The configuration set headers are present and emails are sent if configuration_set is set in setting', function (): void {
    Event::fake(MessageSent::class);

    $configurationSet = 'test';

    $settings = app(SesSettings::class);
    $settings->configuration_set = $configurationSet;
    $settings->save();

    $notifiable = User::factory()->create();

    $notification = new TestEmailNotification();

    $notifiable->notify($notification);

    Event::assertDispatched(
        fn (MessageSent $event): bool => $event->message->getHeaders()->get('X-SES-CONFIGURATION-SET')->getBody() === $configurationSet
            && $event->message->getHeaders()->get('X-SES-MESSAGE-TAGS')->getBody() === sprintf('app_message_id=%s, tenant_id=%s', EmailMessage::first()->getKey(), Tenant::current()->getKey())
    );
});

it('X-SES-CONFIGURATION-SET is not present if mail.mailers.ses.configuration_set is not', function (): void {
    Event::fake(MessageSent::class);

    Mail::raw(
        'Hello, welcome to Laravel!',
        fn ($message) => $message->to('test@test.com')->subject('Test')
    );

    Event::assertDispatched(
        fn (MessageSent $event): bool => is_null($event->message->getHeaders()->get('X-SES-CONFIGURATION-SET'))
    );
});

it('sends through the SES v2 API with the configuration set and message tags headers', function (): void {
    $settings = app(SesSettings::class);
    $settings->configuration_set = 'test';
    $settings->save();

    $aws = new MockHandler([new Result(['MessageId' => 'test-message-id'])]);

    config([
        'mail.default' => 'ses',
        'mail.mailers.ses.handler' => $aws,
        'services.ses.key' => 'key',
        'services.ses.secret' => 'secret',
    ]);

    User::factory()->create()->notify(new TestEmailNotification());

    expect($aws->count())->toBe(0);

    $command = $aws->getLastCommand();

    // Long headers are folded across lines in the raw MIME message, so unfold them before matching.
    $rawMessage = str_replace("\r\n ", ' ', $command['Content']['Raw']['Data']);

    expect($command->getName())->toBe('SendEmail')
        ->and($rawMessage)->toContain('X-SES-CONFIGURATION-SET: test')
        ->and($rawMessage)->toContain(sprintf('X-SES-MESSAGE-TAGS: app_message_id=%s, tenant_id=%s', EmailMessage::first()->getKey(), Tenant::current()->getKey()));
});

class TestEmailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return MailMessage::make()
            ->subject('Test Subject')
            ->greeting('Test Greeting')
            ->content('This is a test email');
    }
}
