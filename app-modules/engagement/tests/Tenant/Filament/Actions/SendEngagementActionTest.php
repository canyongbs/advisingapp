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

use AdvisingApp\Engagement\Filament\Schemas\Components\EngagementAttachmentsInput;
use AdvisingApp\Engagement\Models\EmailTemplate;
use AdvisingApp\Engagement\Models\Engagement;
use AdvisingApp\IntegrationTwilio\Settings\TwilioSettings;
use AdvisingApp\Notification\Enums\NotificationChannel;
use AdvisingApp\StudentDataModel\Filament\Resources\Students\Pages\ViewStudent;
use AdvisingApp\StudentDataModel\Models\BouncedEmailAddress;
use AdvisingApp\StudentDataModel\Models\BouncedPhoneNumber;
use AdvisingApp\StudentDataModel\Models\Student;
use AdvisingApp\StudentDataModel\Models\StudentPhoneNumber;
use App\Features\EmailAttachmentsFeature;
use App\Models\Media;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Tests\asSuperAdmin;

it('can create an Email Engagement properly', function (): void {
    Queue::fake();

    asSuperAdmin();

    /** @var Student $student */
    $student = Student::factory()->create();

    $faker = fake();

    $subject = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $faker->sentence()]]]]];
    $body = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $faker->paragraph()]]]]];

    Livewire::test(ViewStudent::class, [
        'record' => $student->getKey(),
    ])
        ->mountAction('engage')
        ->setActionData([
            'channel' => NotificationChannel::Email->value,
            'recipient_route_id' => $student->primaryEmailAddress?->getKey(),
            'subject' => $subject,
            'body' => $body,
        ])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($student->engagements()->count())->toBe(1);
    expect($student->engagements()->first()->channel)->toEqual(NotificationChannel::Email);
    expect($student->engagements()->first()->subject)->toEqual($subject);
    expect($student->engagements()->first()->body)->toEqual($body);
});

it('can create an SMS Engagement properly', function (): void {
    Queue::fake();

    asSuperAdmin();

    $settings = app(TwilioSettings::class);
    $settings->account_sid = 'abc123';
    $settings->auth_token = 'abc123';
    $settings->from_number = '+11231231234';
    $settings->save();

    /** @var Student $student */
    $student = Student::factory()->create();

    $faker = fake();

    $body = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $faker->paragraph()]]]]];

    Livewire::test(ViewStudent::class, [
        'record' => $student->getKey(),
    ])
        ->mountAction('engage')
        ->setActionData([
            'channel' => NotificationChannel::Sms->value,
            'recipient_route_id' => $student->primaryPhoneNumber?->getKey(),
            'body' => $body,
        ])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($student->engagements()->count())->toBe(1);
    expect($student->engagements()->first()->channel)->toEqual(NotificationChannel::Sms);
    expect($student->engagements()->first()->body)->toEqual($body);
});

it('shows no-contact-info message when student has no valid email or sms', function (): void {
    asSuperAdmin();

    /** @var Student $student */
    $student = Student::factory()->create();

    // Remove all emails and phones
    $student->emailAddresses()->delete();
    $student->primary_email_id = null;
    $student->phoneNumbers()->delete();
    $student->primary_phone_id = null;

    $student->save();
    $student->refresh();

    expect($student->hasAnyValidContactRoute())->toBeFalse();

    Livewire::test(ViewStudent::class, [
        'record' => $student->getKey(),
    ])
        ->assertActionDisabled('engage');
});

it('disables channel options when student has bounced email and no phone', function (): void {
    asSuperAdmin();

    $settings = app(TwilioSettings::class);
    $settings->account_sid = 'abc123';
    $settings->auth_token = 'abc123';
    $settings->from_number = '+11231231234';
    $settings->save();

    /** @var Student $student */
    $student = Student::factory()->create();

    // Remove all non-primary emails so bouncing the primary covers all emails
    $primaryEmail = $student->primaryEmailAddress;
    $student->emailAddresses()->where('id', '!=', $primaryEmail->getKey())->delete();

    // Bounce the primary email
    BouncedEmailAddress::factory()->create([
        'address' => $primaryEmail->address,
    ]);

    // Remove all phones
    $student->phoneNumbers()->delete();
    $student->primary_phone_id = null;
    $student->save();
    $student->refresh();

    expect($student->hasAnyValidContactRoute())->toBeFalse();

    Livewire::test(ViewStudent::class, [
        'record' => $student->getKey(),
    ])
        ->assertActionDisabled('engage');
});

it('excludes bounced phones from sms channel options', function (): void {
    asSuperAdmin();

    $settings = app(TwilioSettings::class);
    $settings->account_sid = 'abc123';
    $settings->auth_token = 'abc123';
    $settings->from_number = '+11231231234';
    $settings->save();

    /** @var Student $student */
    $student = Student::factory()->create();

    // Remove all emails and phones
    $student->emailAddresses()->delete();
    $student->primary_email_id = null;
    $student->phoneNumbers()->delete();
    $student->primary_phone_id = null;

    // Add a bounced phone as the only phone
    $phoneNumber = StudentPhoneNumber::factory()
        ->for($student, 'student')
        ->create();

    BouncedPhoneNumber::factory()->create([
        'number' => $phoneNumber->number,
    ]);

    $student->primaryPhoneNumber()->associate($phoneNumber);
    $student->save();
    $student->refresh();

    expect($student->canReceiveSms())->toBeFalse();
    expect($student->hasAnyValidContactRoute())->toBeFalse();

    Livewire::test(ViewStudent::class, [
        'record' => $student->getKey(),
    ])
        ->assertActionDisabled('engage');
});

it('enables action when student has no valid email but valid sms', function (): void {
    asSuperAdmin();

    $settings = app(TwilioSettings::class);
    $settings->account_sid = 'abc123';
    $settings->auth_token = 'abc123';
    $settings->from_number = '+11231231234';
    $settings->save();

    /** @var Student $student */
    $student = Student::factory()->create();

    // Remove all emails
    $student->emailAddresses()->delete();
    $student->primary_email_id = null;
    $student->save();
    $student->refresh();

    expect($student->hasValidEmail())->toBeFalse();
    expect($student->hasValidSms())->toBeTrue();

    Livewire::test(ViewStudent::class, [
        'record' => $student->getKey(),
    ])
        ->assertActionEnabled('engage');
});

describe('attachments', function (): void {
    $sendEmail = function (Student $student, array $attachments): Testable {
        $subject = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Subject']]]]];
        $body = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Body']]]]];

        return Livewire::test(ViewStudent::class, [
            'record' => $student->getKey(),
        ])
            ->mountAction('engage')
            ->fillForm([
                'channel' => NotificationChannel::Email->value,
                'recipient_route_id' => $student->primaryEmailAddress?->getKey(),
                'subject' => $subject,
                'body' => $body,
                'attachments' => $attachments,
            ])
            ->callMountedAction();
    };

    beforeEach(function (): void {
        Queue::fake();
        Storage::fake('s3');

        asSuperAdmin();
    });

    it('attaches the uploaded files to the email engagement', function () use ($sendEmail): void {
        EmailAttachmentsFeature::activate();

        $student = Student::factory()->create();

        $sendEmail($student, [
            UploadedFile::fake()->createWithContent('Quarterly Report.txt', 'Quarterly report'),
            UploadedFile::fake()->createWithContent('Agenda.csv', "item,time\nintro,10"),
        ])->assertHasNoFormErrors();

        $engagement = $student->engagements()->first();

        expect($engagement->getAttachments()->map(fn (Media $media): string => $media->getDownloadFilename())->all())
            ->toEqualCanonicalizing(['Quarterly Report.txt', 'Agenda.csv'])
            ->and($engagement->getAttachments()->pluck('disk')->unique()->all())->toBe(['s3']);
    });

    it('rejects attachments larger than 25 MB in total', function () use ($sendEmail): void {
        EmailAttachmentsFeature::activate();

        $student = Student::factory()->create();

        $sendEmail($student, [
            UploadedFile::fake()->create('First.pdf', 13 * 1024, 'application/pdf'),
            UploadedFile::fake()->create('Second.pdf', 13 * 1024, 'application/pdf'),
        ])->assertHasFormErrors(['attachments' => 'The file attachments must not be larger than 25 MB in total.']);

        expect($student->engagements()->count())->toBe(0);
    });

    it('does not attach files while the feature is inactive', function () use ($sendEmail): void {
        EmailAttachmentsFeature::deactivate();

        $student = Student::factory()->create();

        $sendEmail($student, [
            UploadedFile::fake()->createWithContent('Quarterly Report.txt', 'Quarterly report'),
        ])->assertHasNoFormErrors();

        expect($student->engagements()->count())->toBe(1)
            ->and($student->engagements()->first()->getAttachments())->toBeEmpty();
    });

    it('adds the template attachments when a template is loaded, and copies them to the email when it is sent', function (): void {
        EmailAttachmentsFeature::activate();

        $student = Student::factory()->create();

        $template = EmailTemplate::factory()->create();

        $templateAttachment = $template->addMedia(UploadedFile::fake()->createWithContent('Orientation Guide.pdf', 'guide'))
            ->usingName('Orientation Guide')
            ->toMediaCollection('attachments');

        $loadTemplate = TestAction::make('loadEmailTemplate')->schemaComponent('emailBody', schema: 'mountedActionSchema0');

        Livewire::test(ViewStudent::class, [
            'record' => $student->getKey(),
        ])
            ->mountAction('engage')
            ->fillForm([
                'channel' => NotificationChannel::Email->value,
                'recipient_route_id' => $student->primaryEmailAddress?->getKey(),
                'subject' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Subject']]]]],
                'attachments' => [
                    UploadedFile::fake()->createWithContent('Agenda.csv', "item,time\nintro,10"),
                ],
            ])
            ->mountAction($loadTemplate)
            ->fillForm(['emailTemplate' => $template->getKey()])
            ->callMountedAction()
            // The uploader is told to reload, and lists the unsaved upload alongside the template's file.
            ->assertDispatched(EngagementAttachmentsInput::FILES_ADDED_EVENT)
            ->assertSchemaComponentExists(
                'attachments',
                'mountedActionSchema0',
                checkComponentUsing: fn (EngagementAttachmentsInput $component): bool => collect($component->getUploadedFiles())->pluck('name')->all() === ['Agenda.csv', 'Orientation Guide.pdf'],
            )
            // Loading the same template again does not add its files twice.
            ->mountAction($loadTemplate)
            ->fillForm(['emailTemplate' => $template->getKey()])
            ->callMountedAction()
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $engagement = $student->engagements()->sole();

        expect($engagement->getAttachments()->map(fn (Media $media): string => $media->getDownloadFilename())->all())
            ->toEqualCanonicalizing(['Agenda.csv', 'Orientation Guide.pdf'])
            ->and($engagement->getAttachments()->pluck('model_type')->unique()->all())->toBe([$engagement->getMorphClass()])
            ->and($template->refresh()->getMedia('attachments')->pluck('uuid')->all())->toBe([$templateAttachment->uuid]);
    });

    it('counts the template attachments towards the 25 MB total', function () use ($sendEmail): void {
        EmailAttachmentsFeature::activate();

        $student = Student::factory()->create();

        $templateAttachment = EmailTemplate::factory()->create()
            ->addMedia(UploadedFile::fake()->createWithContent('First.txt', 'first'))
            ->toMediaCollection('attachments');

        $templateAttachment->update(['size' => 13 * 1024 * 1024]);

        $sendEmail($student, [
            $templateAttachment->uuid => $templateAttachment->uuid,
            UploadedFile::fake()->create('Second.pdf', 13 * 1024, 'application/pdf'),
        ])->assertHasFormErrors(['attachments' => 'The file attachments must not be larger than 25 MB in total.']);

        expect($student->engagements()->count())->toBe(0);
    });

    it('does not copy a submitted file that is not an email template attachment', function () use ($sendEmail): void {
        EmailAttachmentsFeature::activate();

        $student = Student::factory()->create();

        $otherEngagementAttachment = Engagement::factory()->email()->create()
            ->addMedia(UploadedFile::fake()->createWithContent('Private Notes.txt', 'private'))
            ->toMediaCollection('attachments');

        $templateInlineImage = EmailTemplate::factory()->create()
            ->addMedia(UploadedFile::fake()->image('inline.png'))
            ->toMediaCollection('content');

        $sendEmail($student, [
            $otherEngagementAttachment->uuid => $otherEngagementAttachment->uuid,
            $templateInlineImage->uuid => $templateInlineImage->uuid,
        ])->assertHasNoFormErrors();

        expect($student->engagements()->sole()->getAttachments())->toBeEmpty();
    });

    it('does not copy an email template attachment into the body as an image', function (): void {
        EmailAttachmentsFeature::activate();
        Storage::fake('s3-public');

        $student = Student::factory()->create();

        $templateAttachment = EmailTemplate::factory()->create()
            ->addMedia(UploadedFile::fake()->image('Campus Map.png'))
            ->toMediaCollection('attachments');

        Livewire::test(ViewStudent::class, [
            'record' => $student->getKey(),
        ])
            ->mountAction('engage')
            ->fillForm([
                'channel' => NotificationChannel::Email->value,
                'recipient_route_id' => $student->primaryEmailAddress?->getKey(),
                'subject' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Subject']]]]],
                'body' => ['type' => 'doc', 'content' => [['type' => 'image', 'attrs' => ['id' => $templateAttachment->uuid]]]],
            ])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        expect($student->engagements()->sole()->getMedia('body'))->toBeEmpty()
            ->and(Storage::disk('s3-public')->allFiles())->toBeEmpty();
    });
});
