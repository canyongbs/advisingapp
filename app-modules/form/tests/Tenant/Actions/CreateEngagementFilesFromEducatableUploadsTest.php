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

use AdvisingApp\Application\Database\Seeders\ApplicationSubmissionStateSeeder;
use AdvisingApp\Application\Models\Application;
use AdvisingApp\Application\Models\ApplicationField;
use AdvisingApp\Application\Models\ApplicationFieldSubmission;
use AdvisingApp\Application\Models\ApplicationSubmission;
use AdvisingApp\Engagement\Models\EngagementFile;
use AdvisingApp\Form\Actions\CreateEngagementFilesFromEducatableUploads;
use AdvisingApp\Form\Filament\Blocks\EducatableUploadFormFieldBlock;
use AdvisingApp\Form\Filament\Blocks\UploadFormFieldBlock;
use AdvisingApp\Form\Models\Form;
use AdvisingApp\Form\Models\FormField;
use AdvisingApp\Form\Models\FormFieldSubmission;
use AdvisingApp\Form\Models\FormSubmission;
use AdvisingApp\Form\Models\SubmissibleField;
use AdvisingApp\Form\Models\Submission;
use AdvisingApp\MeetingCenter\Models\Event;
use AdvisingApp\MeetingCenter\Models\EventAttendee;
use AdvisingApp\MeetingCenter\Models\EventRegistrationFormField;
use AdvisingApp\MeetingCenter\Models\EventRegistrationFormFieldSubmission;
use AdvisingApp\MeetingCenter\Models\EventRegistrationFormSubmission;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Models\Media;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

use function Pest\Laravel\seed;

/**
 * @return array{0: Submission, 1: SubmissibleField, 2: Model|null}
 */
$createSubmissionWithField = function (string $submissionKind, string $fieldType): array {
    $fieldAttributes = ['type' => $fieldType, 'config' => []];

    if ($submissionKind === 'application by a student') {
        seed(ApplicationSubmissionStateSeeder::class);

        $application = Application::factory()->create();
        $field = ApplicationField::factory()->create([...$fieldAttributes, 'application_id' => $application->getKey()]);
        $student = Student::factory()->create();

        $submission = ApplicationSubmission::factory()->create([
            'application_id' => $application->getKey(),
            'author_type' => $student->getMorphClass(),
            'author_id' => $student->getKey(),
        ]);

        return [$submission, $field, $student];
    }

    if ($submissionKind === 'event registration') {
        $event = Event::factory()->create();
        $form = $event->eventRegistrationForm;
        $attendee = EventAttendee::factory()->create(['event_id' => $event->getKey()]);

        $submission = EventRegistrationFormSubmission::factory()->create([
            'form_id' => $form->getKey(),
            'event_attendee_id' => $attendee->getKey(),
        ]);

        $field = EventRegistrationFormField::factory()->create([...$fieldAttributes, 'form_id' => $form->getKey()]);

        return [$submission, $field, $attendee];
    }

    $form = Form::factory()->create();
    $field = FormField::factory()->create([...$fieldAttributes, 'form_id' => $form->getKey()]);

    $author = match ($submissionKind) {
        'form by a student' => Student::factory()->create(),
        'form by a prospect' => Prospect::factory()->create(),
        default => null,
    };

    $submission = FormSubmission::factory()->create([
        'form_id' => $form->getKey(),
        'author_type' => $author?->getMorphClass(),
        'author_id' => $author?->getKey(),
    ]);

    return [$submission, $field, $author];
};

$attachUpload = function (Submission $submission, SubmissibleField $field): Media {
    $submission->fields()->attach($field->getKey(), [
        'id' => Str::orderedUuid(),
        'response' => '',
    ]);

    $fieldSubmission = $submission->fields()->findOrFail($field->getKey())->pivot;

    assert($fieldSubmission instanceof FormFieldSubmission || $fieldSubmission instanceof ApplicationFieldSubmission || $fieldSubmission instanceof EventRegistrationFormFieldSubmission);

    return $fieldSubmission
        ->addMediaFromString('transcript')
        ->usingFileName('transcript.pdf')
        ->toMediaCollection('files', 's3');
};

beforeEach(function (): void {
    Storage::fake('s3');
});

it('links an engagement file for an educatable upload to the author', function (string $submissionKind) use ($createSubmissionWithField, $attachUpload): void {
    [$submission, $field, $author] = $createSubmissionWithField($submissionKind, EducatableUploadFormFieldBlock::type());

    assert($author instanceof Student || $author instanceof Prospect);

    $media = $attachUpload($submission, $field);

    expect(EngagementFile::query()->exists())->toBeFalse()
        ->and($media->created_by_id)->toBeNull();

    app(CreateEngagementFilesFromEducatableUploads::class)($submission);

    $engagementFile = $author->engagementFiles()->sole();
    $engagementFileMedia = $engagementFile->getFirstMedia('file');

    expect($engagementFile->description)->toBe("Uploaded via form: {$submission->submissible->name} - {$field->label}")
        ->and($engagementFileMedia?->file_name)->toBe('transcript.pdf')
        ->and($engagementFileMedia?->createdBy?->is($author))->toBeTrue()
        ->and($media->refresh()->createdBy?->is($author))->toBeTrue();
})->with([
    'form submission by a student' => ['form by a student'],
    'form submission by a prospect' => ['form by a prospect'],
    'application submission by a student' => ['application by a student'],
]);

it('does not create an engagement file for an event attendee', function () use ($createSubmissionWithField, $attachUpload): void {
    [$submission, $field, $attendee] = $createSubmissionWithField('event registration', EducatableUploadFormFieldBlock::type());

    $media = $attachUpload($submission, $field);

    expect($media->created_by_id)->toBeNull();

    app(CreateEngagementFilesFromEducatableUploads::class)($submission);

    expect(EngagementFile::query()->exists())->toBeFalse()
        ->and($media->refresh()->createdBy?->is($attendee))->toBeTrue();
});

it('does not create an engagement file when the submission has no author', function () use ($createSubmissionWithField, $attachUpload): void {
    [$submission, $field] = $createSubmissionWithField('form without an author', EducatableUploadFormFieldBlock::type());

    $media = $attachUpload($submission, $field);

    app(CreateEngagementFilesFromEducatableUploads::class)($submission);

    expect(EngagementFile::query()->exists())->toBeFalse()
        ->and($media->refresh()->created_by_id)->toBeNull();
});

it('does not create an engagement file for a standard upload field', function () use ($createSubmissionWithField, $attachUpload): void {
    [$submission, $field] = $createSubmissionWithField('form by a student', UploadFormFieldBlock::type());

    $attachUpload($submission, $field);

    app(CreateEngagementFilesFromEducatableUploads::class)($submission);

    expect(EngagementFile::query()->exists())->toBeFalse();
});
