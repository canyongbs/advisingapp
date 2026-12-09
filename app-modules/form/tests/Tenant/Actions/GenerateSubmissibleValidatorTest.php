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

use AdvisingApp\Form\Actions\GenerateSubmissibleValidation;
use AdvisingApp\Form\Actions\GenerateSubmissibleValidator;
use AdvisingApp\Form\Filament\Blocks\EducatableUploadFormFieldBlock;
use AdvisingApp\Form\Filament\Blocks\UploadFormFieldBlock;
use AdvisingApp\Form\Models\Form;
use AdvisingApp\Form\Models\FormField;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * @param array<int, array<string, string>> $files
 *
 * @return array{0: Validator, 1: string}
 */
$validateUploadField = function (string $type, bool $isWizard, array $files): array {
    $form = Form::factory()
        ->has(FormField::factory()->state([
            'type' => $type,
            'is_required' => true,
            'config' => [],
        ]), 'fields')
        ->create(['is_wizard' => $isWizard, 'recaptcha_enabled' => false]);

    $field = $form->fields()->firstOrFail();
    $data = [$field->getKey() => $files];
    $errorPrefix = $field->getKey();

    if ($isWizard) {
        $step = $form->steps()->create(['label' => 'Documents', 'sort' => 1]);
        $field->step()->associate($step);
        $field->save();
        $data = [$step->label => $data];
        $errorPrefix = "{$step->label}.{$errorPrefix}";
    }

    $validator = (new GenerateSubmissibleValidator(
        Request::create('/', 'POST', $data),
        app(GenerateSubmissibleValidation::class),
    ))($form);

    return [$validator, $errorPrefix];
};

$uploadFieldTypes = [
    'upload field' => [UploadFormFieldBlock::type()],
    'educatable upload field' => [EducatableUploadFormFieldBlock::type()],
];

$formLayouts = [
    'single-step form' => [false],
    'multi-step form' => [true],
];

it('preserves zero-valued dropdown responses', function (bool $isRequired, bool $isWizard): void {
    $form = Form::factory()
        ->has(FormField::factory()->state([
            'type' => 'select',
            'is_required' => $isRequired,
            'config' => ['options' => ['0%', '1%']],
        ]), 'fields')
        ->create(['is_wizard' => $isWizard, 'recaptcha_enabled' => false]);

    $field = $form->fields()->firstOrFail();
    $data = [$field->getKey() => '0'];

    if ($isWizard) {
        $step = $form->steps()->create(['label' => 'Choices', 'sort' => 1]);
        $field->step()->associate($step);
        $field->save();
        $data = [$step->label => $data];
    }

    $validator = (new GenerateSubmissibleValidator(
        Request::create('/', 'POST', $data),
        app(GenerateSubmissibleValidation::class),
    ))($form);

    expect($validator->passes())->toBeTrue()
        ->and($validator->validated())->toBe($data);
})->with([
    'required single-step field' => [true, false],
    'optional single-step field' => [false, false],
    'required multi-step field' => [true, true],
    'optional multi-step field' => [false, true],
]);

it('omits blank optional responses', function (mixed $response): void {
    $form = Form::factory()
        ->has(FormField::factory()->state([
            'type' => 'select',
            'is_required' => false,
            'config' => ['options' => ['0%', '1%']],
        ]), 'fields')
        ->create(['is_wizard' => false, 'recaptcha_enabled' => false]);

    $field = $form->fields()->firstOrFail();

    $validator = (new GenerateSubmissibleValidator(
        Request::create('/', 'POST', [$field->getKey() => $response]),
        app(GenerateSubmissibleValidation::class),
    ))($form);

    expect($validator->passes())->toBeTrue()
        ->and($validator->validated())->toBe([]);
})->with([
    'null' => [null],
    'empty string' => [''],
    'empty array' => [[]],
]);

it('accepts a temporary upload for upload fields', function (string $type, bool $isWizard) use ($validateUploadField): void {
    [$validator] = $validateUploadField($type, $isWizard, [
        ['path' => 'tmp/' . Str::uuid() . '.pdf', 'originalFileName' => 'transcript.pdf'],
    ]);

    expect($validator->passes())->toBeTrue();
})->with($uploadFieldTypes)->with($formLayouts);

it('rejects an upload path that is not a temporary upload', function (string $type, bool $isWizard, string $path) use ($validateUploadField): void {
    [$validator, $errorPrefix] = $validateUploadField($type, $isWizard, [
        ['path' => $path, 'originalFileName' => 'transcript.pdf'],
    ]);

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->has("{$errorPrefix}.0.path"))->toBeTrue();
})->with($uploadFieldTypes)->with($formLayouts)->with([
    'outside the temporary directory' => ['1/transcript.pdf'],
    'uppercase temporary directory' => ['TMP/9b2f6d34-6a3e-4c1f-9a0e-2f4b8c1d7e55.pdf'],
    'parent directory segment' => ['tmp/../1/transcript.pdf'],
    'file name that is not a UUID' => ['tmp/transcript.pdf'],
    'trailing newline' => ["tmp/9b2f6d34-6a3e-4c1f-9a0e-2f4b8c1d7e55.pdf\n"],
]);

it('requires the original file name for upload fields', function (string $type, bool $isWizard) use ($validateUploadField): void {
    [$validator, $errorPrefix] = $validateUploadField($type, $isWizard, [
        ['path' => 'tmp/' . Str::uuid() . '.pdf'],
    ]);

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->has("{$errorPrefix}.0.originalFileName"))->toBeTrue();
})->with($uploadFieldTypes)->with($formLayouts);
