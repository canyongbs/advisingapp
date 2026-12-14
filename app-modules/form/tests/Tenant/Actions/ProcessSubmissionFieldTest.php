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
use AdvisingApp\Application\Models\ApplicationSubmission;
use AdvisingApp\Engagement\Models\EngagementFile;
use AdvisingApp\Form\Actions\ProcessSubmissionField;
use AdvisingApp\Form\Filament\Blocks\EducatableUploadFormFieldBlock;
use AdvisingApp\Form\Filament\Blocks\UploadFormFieldBlock;
use AdvisingApp\Form\Models\Form;
use AdvisingApp\Form\Models\FormField;
use AdvisingApp\Form\Models\FormSubmission;
use AdvisingApp\Form\Models\SubmissibleField;
use AdvisingApp\Form\Models\Submission;
use AdvisingApp\MeetingCenter\Models\Event;
use AdvisingApp\MeetingCenter\Models\EventAttendee;
use AdvisingApp\MeetingCenter\Models\EventRegistrationFormField;
use AdvisingApp\MeetingCenter\Models\EventRegistrationFormSubmission;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Models\Media;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

use function Pest\Laravel\seed;

/**
 * @return array{0: Submission, 1: SubmissibleField}
 */
$createSubmissionWithField = function (string $submissionKind, string $fieldType): array {
    $fieldAttributes = ['type' => $fieldType, 'config' => []];

    if ($submissionKind === 'application') {
        seed(ApplicationSubmissionStateSeeder::class);

        $application = Application::factory()->create();
        $field = ApplicationField::factory()->create([...$fieldAttributes, 'application_id' => $application->getKey()]);
        $student = Student::factory()->create();

        $submission = ApplicationSubmission::factory()->create([
            'application_id' => $application->getKey(),
            'author_type' => $student->getMorphClass(),
            'author_id' => $student->getKey(),
        ]);

        return [$submission, $field];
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

        return [$submission, $field];
    }

    $form = Form::factory()->create();
    $field = FormField::factory()->create([...$fieldAttributes, 'form_id' => $form->getKey()]);
    $student = $submissionKind === 'form' ? Student::factory()->create() : null;

    $submission = FormSubmission::factory()->create([
        'form_id' => $form->getKey(),
        'author_type' => $student?->getMorphClass(),
        'author_id' => $student?->getKey(),
    ]);

    return [$submission, $field];
};

$processUpload = function (Submission $submission, SubmissibleField $field, string $path): void {
    app(ProcessSubmissionField::class)(
        $submission,
        $field->getKey(),
        [['path' => $path, 'originalFileName' => 'transcript.pdf']],
        [$field->getKey() => $field->type],
    );
};

it('attaches a temporary upload to the submission for an educatable upload field', function (string $submissionKind, int $expectedLinkedEngagementFiles) use ($createSubmissionWithField, $processUpload): void {
    Storage::fake('s3');

    [$submission, $field] = $createSubmissionWithField($submissionKind, EducatableUploadFormFieldBlock::type());

    $path = 'tmp/' . Str::uuid() . '.pdf';
    Storage::disk('s3')->put($path, 'transcript');

    expect(EngagementFile::query()->count())->toBe(0)
        ->and(DB::table('engagement_file_entities')->count())->toBe(0);

    $processUpload($submission, $field, $path);

    $fieldSubmission = $submission->fields()->findOrFail($field->getKey())->pivot;

    expect($fieldSubmission->getMedia('files'))->toHaveCount(1)
        ->and(EngagementFile::query()->count())->toBe(1)
        ->and(DB::table('engagement_file_entities')->count())->toBe($expectedLinkedEngagementFiles)
        ->and(Storage::disk('s3')->exists($path))->toBeFalse();
})->with([
    'form submission' => ['form', 1],
    'application submission' => ['application', 1],
    'event registration submission' => ['event registration', 0],
]);

it('removes the temporary upload when an educatable upload has no author to attach to', function () use ($createSubmissionWithField, $processUpload): void {
    Storage::fake('s3');

    [$submission, $field] = $createSubmissionWithField('form without an author', EducatableUploadFormFieldBlock::type());

    $path = 'tmp/' . Str::uuid() . '.pdf';
    Storage::disk('s3')->put($path, 'transcript');

    $processUpload($submission, $field, $path);

    expect(Storage::disk('s3')->exists($path))->toBeFalse()
        ->and(Media::query()->count())->toBe(0)
        ->and(EngagementFile::query()->count())->toBe(0);
});

it('does not process an upload path that is not a temporary upload', function (string $submissionKind, string $fieldType) use ($createSubmissionWithField, $processUpload): void {
    Storage::fake('s3');

    [$submission, $field] = $createSubmissionWithField($submissionKind, $fieldType);

    $path = '1/transcript.pdf';
    Storage::disk('s3')->put($path, 'transcript');

    expect(fn () => $processUpload($submission, $field, $path))->toThrow(InvalidArgumentException::class);

    expect(Storage::disk('s3')->exists($path))->toBeTrue()
        ->and(Media::query()->count())->toBe(0)
        ->and(EngagementFile::query()->count())->toBe(0);
})->with([
    'form submission' => ['form'],
    'form submission without an author' => ['form without an author'],
    'application submission' => ['application'],
    'event registration submission' => ['event registration'],
])->with([
    'upload field' => [UploadFormFieldBlock::type()],
    'educatable upload field' => [EducatableUploadFormFieldBlock::type()],
]);
