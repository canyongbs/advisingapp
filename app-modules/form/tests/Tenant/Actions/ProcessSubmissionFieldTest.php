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

use AdvisingApp\Form\Actions\ProcessSubmissionField;
use AdvisingApp\Form\Filament\Blocks\EducatableUploadFormFieldBlock;
use AdvisingApp\Form\Filament\Blocks\UploadFormFieldBlock;
use AdvisingApp\Form\Models\Form;
use AdvisingApp\Form\Models\FormField;
use AdvisingApp\Form\Models\FormSubmission;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Models\Media;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * @return array{0: FormSubmission, 1: FormField, 2: Student}
 */
$createSubmissionWithField = function (string $type): array {
    $student = Student::factory()->create();

    $form = Form::factory()->create();

    $field = FormField::factory()->create([
        'form_id' => $form->getKey(),
        'type' => $type,
        'config' => [],
    ]);

    $submission = FormSubmission::factory()->create([
        'form_id' => $form->getKey(),
        'author_type' => $student->getMorphClass(),
        'author_id' => $student->getKey(),
    ]);

    return [$submission, $field, $student];
};

it('attaches a temporary upload to the submission and the author for an educatable upload field', function () use ($createSubmissionWithField): void {
    Storage::fake('s3');

    [$submission, $field, $student] = $createSubmissionWithField(EducatableUploadFormFieldBlock::type());

    $path = 'tmp/' . Str::uuid() . '.pdf';
    Storage::disk('s3')->put($path, 'transcript');

    expect($student->engagementFiles()->count())->toBe(0);

    app(ProcessSubmissionField::class)(
        $submission,
        $field->getKey(),
        [['path' => $path, 'originalFileName' => 'transcript.pdf']],
        [$field->getKey() => $field->type],
    );

    $fieldSubmission = $submission->fields()->findOrFail($field->getKey())->pivot;

    expect($fieldSubmission->getMedia('files'))->toHaveCount(1)
        ->and($student->engagementFiles()->count())->toBe(1)
        ->and(Storage::disk('s3')->exists($path))->toBeFalse();
});

it('does not process an upload path that is not a temporary upload', function (string $type) use ($createSubmissionWithField): void {
    Storage::fake('s3');

    [$submission, $field, $student] = $createSubmissionWithField($type);

    $path = '1/transcript.pdf';
    Storage::disk('s3')->put($path, 'transcript');

    expect(fn () => app(ProcessSubmissionField::class)(
        $submission,
        $field->getKey(),
        [['path' => $path, 'originalFileName' => 'transcript.pdf']],
        [$field->getKey() => $field->type],
    ))->toThrow(InvalidArgumentException::class);

    expect(Storage::disk('s3')->exists($path))->toBeTrue()
        ->and(Media::query()->count())->toBe(0)
        ->and($student->engagementFiles()->count())->toBe(0);
})->with([
    'upload field' => [UploadFormFieldBlock::type()],
    'educatable upload field' => [EducatableUploadFormFieldBlock::type()],
]);
