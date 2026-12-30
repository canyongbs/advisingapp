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

use AdvisingApp\Ai\Enums\AiModel;
use AdvisingApp\Ai\Services\TestAiService;
use AdvisingApp\Ai\Settings\AiIntegratedAssistantSettings;
use AdvisingApp\Engagement\Filament\Resources\EmailTemplates\Pages\CreateEmailTemplate;
use App\Features\EmailTemplateSubjectFeature;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Mockery\MockInterface;

use function Tests\asSuperAdmin;

beforeEach(function (): void {
    asSuperAdmin();

    $aiIntegratedAssistantSettings = app(AiIntegratedAssistantSettings::class);
    $aiIntegratedAssistantSettings->default_model = AiModel::Test;
    $aiIntegratedAssistantSettings->save();
});

it('fills the subject and content of the email template from the ai response', function (): void {
    /** @phpstan-ignore method.notFound */
    $this->mock(
        TestAiService::class,
        fn (MockInterface $mock) => $mock
            ->shouldReceive('complete')
            ->once()
            ->andReturn("Welcome to Campus\nHello there, we are glad you are here."),
    );

    $component = Livewire::test(CreateEmailTemplate::class)
        ->callAction(
            TestAction::make('draftWithAi')->schemaComponent(),
            ['instructions' => 'Welcome a new student to campus.'],
        )
        ->assertHasNoErrors();

    expect(data_get($component->get('data.subject'), 'content.0.content.0.text'))
        ->toBe('Welcome to Campus')
        ->and(data_get($component->get('data.content'), 'content.0.content.0.text'))
        ->toBe('Hello there, we are glad you are here.');
});

it('keeps the whole ai response as the content when the `EmailTemplateSubjectFeature` is inactive', function (): void {
    EmailTemplateSubjectFeature::deactivate();

    /** @phpstan-ignore method.notFound */
    $this->mock(
        TestAiService::class,
        fn (MockInterface $mock) => $mock
            ->shouldReceive('complete')
            ->once()
            ->andReturn("Welcome to Campus\nHello there, we are glad you are here."),
    );

    $component = Livewire::test(CreateEmailTemplate::class)
        ->callAction(
            TestAction::make('draftWithAi')->schemaComponent(),
            ['instructions' => 'Welcome a new student to campus.'],
        )
        ->assertHasNoErrors();

    expect(data_get($component->get('data.subject'), 'content.0.content.0.text'))->toBeNull()
        ->and(data_get($component->get('data.content'), 'content.0.content.0.text'))
        ->toBe("Welcome to Campus\nHello there, we are glad you are here.");
});
