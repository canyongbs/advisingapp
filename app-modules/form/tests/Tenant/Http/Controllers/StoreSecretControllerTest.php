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
use AdvisingApp\Form\Filament\Blocks\PasswordFormFieldBlock;
use AdvisingApp\Form\Models\Form;
use AdvisingApp\Form\Models\FormField;
use AdvisingApp\Form\Models\FormSubmission;
use AdvisingApp\Form\Models\Secret;
use AdvisingApp\MeetingCenter\Models\Event;
use App\Features\PasswordFormFieldFeature;
use App\Settings\LicenseSettings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

use function Pest\Laravel\options;
use function Pest\Laravel\postJson;
use function Pest\Laravel\seed;

beforeEach(function (): void {
    PasswordFormFieldFeature::activate();
});

it('stores the password encrypted without relating it to anything', function (): void {
    $response = postJson(route('widgets.forms.store-secret'), ['value' => 'hunter2'])
        ->assertOk()
        ->assertJsonStructure(['id']);

    $secret = Secret::query()->findOrFail($response->json('id'));

    expect(Crypt::decryptString($secret->value))->toBe('hunter2')
        ->and($secret->value)->not->toContain('hunter2')
        ->and($secret->related_id)->toBeNull();
});

it('preserves leading and trailing password whitespace', function (): void {
    $response = postJson(route('widgets.forms.store-secret'), ['value' => ' secret '])
        ->assertOk()
        ->assertJsonStructure(['id']);

    $secret = Secret::query()->findOrFail($response->json('id'));

    expect(Crypt::decryptString($secret->value))->toBe(' secret ');
});

it('stores a whitespace-only password instead of removing it', function (): void {
    $response = postJson(route('widgets.forms.store-secret'), ['value' => '   '])
        ->assertOk()
        ->assertJsonStructure(['id']);

    $secret = Secret::query()->findOrFail($response->json('id'));

    expect(Crypt::decryptString($secret->value))->toBe('   ');
});

it('replaces the value of a previous unattached secret', function (): void {
    $secret = Secret::factory()->create();

    postJson(route('widgets.forms.store-secret'), [
        'value' => 'new-password',
        'previous_secret_id' => $secret->getKey(),
    ])->assertOk()->assertJson(['id' => $secret->getKey()]);

    expect(Crypt::decryptString($secret->refresh()->value))->toBe('new-password');
});

it('preserves whitespace when replacing a previous secret', function (): void {
    $secret = Secret::factory()->create();

    postJson(route('widgets.forms.store-secret'), [
        'value' => '   ',
        'previous_secret_id' => $secret->getKey(),
    ])->assertOk()->assertJson(['id' => $secret->getKey()]);

    expect(Crypt::decryptString($secret->refresh()->value))->toBe('   ');
});

it('removes a previous secret when no value is given', function (): void {
    $secret = Secret::factory()->create();

    postJson(route('widgets.forms.store-secret'), [
        'value' => null,
        'previous_secret_id' => $secret->getKey(),
    ])->assertOk()->assertJson(['id' => null]);

    expect(Secret::query()->count())->toBe(0);
});

it('does not allow an attached secret to be replaced', function (): void {
    $form = Form::factory()->create();
    $field = FormField::factory()->create(['form_id' => $form->getKey(), 'type' => PasswordFormFieldBlock::type()]);
    $submission = FormSubmission::factory()->create(['form_id' => $form->getKey()]);
    $secret = Secret::factory()->create();
    $submission->fields()->attach($field, ['id' => (string) Str::orderedUuid(), 'response' => $secret->getKey()]);
    $secret->related()->associate($submission->fields()->firstOrFail()->pivot);
    $secret->save();
    $originalValue = $secret->value;

    postJson(route('widgets.forms.store-secret'), [
        'value' => 'new-password',
        'previous_secret_id' => $secret->getKey(),
    ])->assertUnprocessable()->assertJsonValidationErrors('previous_secret_id');

    expect($secret->refresh()->value)->toBe($originalValue);
});

// TODO: Cleanup Task (password-form-field-feature): remove this inactive endpoint test after rollout.
it('returns 404 for storage and preflight when the password feature is inactive', function (): void {
    PasswordFormFieldFeature::deactivate();

    $settings = app(LicenseSettings::class);
    $settings->data->addons->onlineForms = false;
    $settings->data->addons->onlineAdmissions = false;
    $settings->data->addons->eventManagement = false;
    $settings->save();

    postJson(route('widgets.forms.store-secret'), ['value' => 'hunter2'])->assertNotFound();
    postJson(route('widgets.forms.store-secret'), [])->assertNotFound();
    options(route('widgets.forms.store-secret.preflight'))->assertNotFound();

    expect(Secret::query()->exists())->toBeFalse();
});

it('allows application embeds with an Online Admissions license', function (): void {
    seed(ApplicationSubmissionStateSeeder::class);

    $settings = app(LicenseSettings::class);
    $settings->data->addons->onlineForms = false;
    $settings->data->addons->onlineAdmissions = true;
    $settings->data->addons->eventManagement = false;
    $settings->save();

    Application::factory()->create([
        'allowed_domains' => ['admissions.example.test'],
    ]);

    postJson(
        route('widgets.forms.store-secret'),
        ['value' => 'admissions-password'],
        ['Origin' => 'https://admissions.example.test'],
    )
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', 'https://admissions.example.test');
});

it('allows event embeds with an Event Management license', function (): void {
    $settings = app(LicenseSettings::class);
    $settings->data->addons->onlineForms = false;
    $settings->data->addons->onlineAdmissions = false;
    $settings->data->addons->eventManagement = true;
    $settings->save();

    $event = Event::factory()->create();
    $event->eventRegistrationForm()->update([
        'allowed_domains' => ['events.example.test'],
    ]);

    options(route('widgets.forms.store-secret.preflight'), [], [
        'Origin' => 'https://events.example.test',
        'Access-Control-Request-Method' => 'POST',
    ])
        ->assertSuccessful()
        ->assertHeader('Access-Control-Allow-Origin', 'https://events.example.test');
});

it('rejects secret storage without a supported license', function (): void {
    $settings = app(LicenseSettings::class);
    $settings->data->addons->onlineForms = false;
    $settings->data->addons->onlineAdmissions = false;
    $settings->data->addons->eventManagement = false;
    $settings->save();

    postJson(route('widgets.forms.store-secret'), ['value' => 'password'])
        ->assertForbidden();
});
