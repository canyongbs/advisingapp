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

use AdvisingApp\Form\Actions\GenerateFormKitSchema;
use AdvisingApp\Form\Models\Form;

it('binds password preparation to raw form submissions', function (): void {
    $schema = app(GenerateFormKitSchema::class)(Form::factory()->make());

    expect($schema['props']['onSubmit'])->toBe('$submitForm')
        ->and($schema['props']['onSubmitRaw'])->toBe('$preparePasswordSubmit');
});

it('generates standardized wizard navigation', function (): void {
    $form = Form::factory()->create(['is_wizard' => true]);

    $form->steps()->createMany([
        ['label' => 'Personal Information', 'sort' => 0],
        ['label' => 'Academic History', 'sort' => 1],
        ['label' => 'Review', 'sort' => 2],
    ]);

    $schema = app(GenerateFormKitSchema::class)->wizardContent([], $form);
    $encodedSchema = json_encode($schema, JSON_THROW_ON_ERROR);

    $nextWrapper = $schema[0]['children'][3]['children'][2]['children'][0];
    $submitWrapper = $schema[0]['children'][3]['children'][2]['children'][1];

    expect($schema[0]['children'][0]['$el'])->toBe('section')
        ->and($schema[0]['children'][0]['children'][0]['attrs']['class'])->toBe('wizard-header')
        ->and($schema[0]['children'][0]['children'][0]['children'][0]['attrs']['class'])->toBe('wizard-title')
        ->and($schema[0]['children'][3]['attrs']['class'])->toBe('step-nav')
        ->and($nextWrapper['children'][0]['$formkit'])->toBe('button')
        ->and($submitWrapper['children'][0]['$formkit'])->toBe('submit')
        ->and($nextWrapper['children'][0])->not->toHaveKey('if')
        ->and($submitWrapper['children'][0])->not->toHaveKey('if')
        ->and($encodedSchema)
        ->toContain('wizard-title')
        ->toContain('$activeStep')
        ->toContain('step-progress')
        ->toContain('$currentStep + \\" of \\" + $totalSteps')
        ->toContain('$percentComplete')
        ->toContain('step-nav__next-btn')
        ->toContain('Back')
        ->toContain('$setStep(-1)')
        ->toContain('Next')
        ->toContain('$setStep(1)')
        ->toContain('Submit')
        ->not->toContain('"$el":"ul"')
        ->not->toContain('$setActiveStep');
});

it('includes a step description below the step title when the step has one', function (): void {
    $form = Form::factory()->create(['is_wizard' => true]);

    $form->steps()->createMany([
        ['label' => 'Personal Information', 'description' => 'Tell us about yourself.', 'sort' => 0],
        ['label' => 'Review', 'sort' => 1],
    ]);

    $schema = app(GenerateFormKitSchema::class)->wizardContent([], $form);

    expect($schema[0]['children'][0]['children'][0]['attrs']['class'])->toBe('wizard-header')
        ->and($schema[0]['children'][0]['children'][0]['children'][1]['attrs']['class'])->toBe('wizard-description')
        ->and($schema[0]['children'][0]['children'][0]['children'][1]['children'])->toBe('Tell us about yourself.')
        ->and($schema[0]['children'][0]['children'][0]['children'])->toHaveCount(2)
        ->and($schema[0]['children'][1]['children'][0]['children'])->toHaveCount(1);
});

it('renders an empty heading block without throwing', function (): void {
    $form = Form::factory()->make();

    $schema = app(GenerateFormKitSchema::class)->content([], [
        ['type' => 'heading', 'attrs' => ['level' => 2]],
    ], $form);

    expect($schema[0])->toBe(['$el' => 'h2', 'children' => []]);
});

it('renders an empty grid column block without throwing', function (): void {
    $form = Form::factory()->make();

    $schema = app(GenerateFormKitSchema::class)->content([], [
        ['type' => 'gridColumn'],
    ], $form);

    expect($schema[0])->toBe(['$el' => 'div', 'children' => [], 'attrs' => ['class' => ['grid-col' => true]]]);
});

it('renders a heading and grid column with content', function (): void {
    $form = Form::factory()->make();

    $schema = app(GenerateFormKitSchema::class)->content([], [
        ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'Title']]],
        ['type' => 'gridColumn', 'content' => [['type' => 'text', 'text' => 'Column content']]],
    ], $form);

    expect($schema[0])->toBe(['$el' => 'h2', 'children' => ['Title']])
        ->and($schema[1])->toBe(['$el' => 'div', 'children' => ['Column content'], 'attrs' => ['class' => ['grid-col' => true]]]);
});
