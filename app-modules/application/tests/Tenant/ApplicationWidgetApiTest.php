<?php

/*
<COPYRIGHT>

    Copyright © 2016-2027, Canyon GBS Inc. All rights reserved.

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
use AdvisingApp\Application\Events\ApplicationSubmissionCreated;
use AdvisingApp\Application\Listeners\NotifySubscribersOfApplicationSubmission;
use AdvisingApp\Application\Models\Application;
use AdvisingApp\Application\Models\ApplicationAuthentication;
use AdvisingApp\Application\Models\ApplicationField;
use AdvisingApp\Application\Models\ApplicationSubmission;
use AdvisingApp\Application\Notifications\ApplicationSubmissionAutoReplyNotification;
use AdvisingApp\Form\Actions\AttachSubmissionSecret;
use AdvisingApp\Form\Actions\ProcessSubmissionField;
use AdvisingApp\Form\Filament\Blocks\TextInputFormFieldBlock;
use AdvisingApp\Form\Http\Middleware\EnsureSubmissibleIsEmbeddableAndAuthorized;
use AdvisingApp\Form\Models\Secret;
use AdvisingApp\Form\Models\Submission;
use AdvisingApp\Form\Support\EncryptedSecretValue;
use AdvisingApp\Prospect\Database\Seeders\ProspectSourceSeeder;
use AdvisingApp\Prospect\Database\Seeders\ProspectStatusSeeder;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Settings\LicenseSettings;
use App\Support\AuthenticationCodeRateLimiter;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\seed;
use function Pest\Laravel\withoutMiddleware;
use function Tests\asSuperAdmin;

test('define is protected with proper feature access control', function (): void {
    withoutMiddleware([EnsureSubmissibleIsEmbeddableAndAuthorized::class]);

    seed(ApplicationSubmissionStateSeeder::class);

    $settings = app(LicenseSettings::class);

    $settings->data->addons->onlineAdmissions = false;

    $settings->save();

    $application = Application::factory()->create();

    get(URL::signedRoute(
        name: 'widgets.applications.api.entry',
        parameters: ['application' => $application],
    ))
        ->assertForbidden()
        ->assertJson([
            'error' => 'Online Admissions is not enabled.',
        ]);

    $settings->data->addons->onlineAdmissions = true;

    $settings->save();

    get(URL::signedRoute(
        name: 'widgets.applications.api.entry',
        parameters: ['application' => $application],
    ))
        ->assertSuccessful();
});

test('request-authentication is protected with proper feature access control', function (): void {
    withoutMiddleware([EnsureSubmissibleIsEmbeddableAndAuthorized::class]);

    seed(ApplicationSubmissionStateSeeder::class);

    $settings = app(LicenseSettings::class);

    $settings->data->addons->onlineAdmissions = false;

    $settings->save();

    $application = Application::factory()->create();

    $prospect = Prospect::factory()->create();

    post(URL::signedRoute(
        name: 'widgets.applications.api.request-authentication',
        parameters: ['application' => $application, 'email' => $prospect->primaryEmailAddress->address],
    ))
        ->assertForbidden()
        ->assertJson([
            'error' => 'Online Admissions is not enabled.',
        ]);

    $settings->data->addons->onlineAdmissions = true;

    $settings->save();

    post(URL::signedRoute(
        name: 'widgets.applications.api.request-authentication',
        parameters: ['application' => $application, 'email' => $prospect->primaryEmailAddress->address],
    ))
        ->assertSuccessful();
});

test('authenticate is protected with proper feature access control', function (): void {
    withoutMiddleware([EnsureSubmissibleIsEmbeddableAndAuthorized::class]);

    seed(ApplicationSubmissionStateSeeder::class);

    $settings = app(LicenseSettings::class);

    $settings->data->addons->onlineAdmissions = false;

    $settings->save();

    $application = Application::factory()->create();

    $code = random_int(100000, 999999);

    $authorization = ApplicationAuthentication::factory()->create([
        'application_id' => $application->id,
        'code' => Hash::make($code),
    ]);

    post(URL::signedRoute(
        name: 'widgets.applications.api.authenticate',
        parameters: ['application' => $application, 'authentication' => $authorization,  'code' => $code],
    ))
        ->assertForbidden()
        ->assertJson([
            'error' => 'Online Admissions is not enabled.',
        ]);

    $settings->data->addons->onlineAdmissions = true;

    $settings->save();

    post(URL::signedRoute(
        name: 'widgets.applications.api.authenticate',
        parameters: ['application' => $application, 'authentication' => $authorization, 'code' => $code],
    ))
        ->assertSuccessful();
});

test('submit is protected with proper feature access control', function (): void {
    withoutMiddleware([EnsureSubmissibleIsEmbeddableAndAuthorized::class]);

    seed(ApplicationSubmissionStateSeeder::class);

    $settings = app(LicenseSettings::class);

    $settings->data->addons->onlineAdmissions = false;

    $settings->save();

    $application = Application::factory()->create();

    $application->content = [];

    $application->save();

    $application->fields()->delete();

    $authorization = ApplicationAuthentication::factory()->create([
        'application_id' => $application->id,
    ]);

    post(URL::signedRoute(
        name: 'widgets.applications.api.submit',
        parameters: ['application' => $application, 'authentication' => $authorization],
    ))
        ->assertForbidden()
        ->assertJson([
            'error' => 'Online Admissions is not enabled.',
        ]);

    $settings->data->addons->onlineAdmissions = true;

    $settings->save();

    post(URL::signedRoute(
        name: 'widgets.applications.api.submit',
        parameters: ['application' => $application, 'authentication' => $authorization],
    ))
        ->assertSuccessful();
});

test('submit rolls back the authentication and secret attachment when processing fails', function (): void {
    withoutMiddleware([EnsureSubmissibleIsEmbeddableAndAuthorized::class]);

    seed(ApplicationSubmissionStateSeeder::class);

    $settings = app(LicenseSettings::class);
    $settings->data->addons->onlineAdmissions = true;
    $settings->save();

    $application = Application::factory()->create([
        'content' => [],
        'is_wizard' => false,
    ]);
    $application->fields()->delete();

    $field = $application->fields()->create([
        'label' => 'Text',
        'type' => TextInputFormFieldBlock::type(),
        'is_required' => false,
        'config' => [],
    ]);
    $application->content = [
        'type' => 'doc',
        'content' => [
            [
                'type' => 'customBlock',
                'attrs' => [
                    'config' => [
                        'fieldId' => $field->getKey(),
                        'label' => $field->label,
                        'isRequired' => $field->is_required,
                    ],
                    'id' => $field->type,
                ],
            ],
        ],
    ];
    $application->save();
    $authentication = ApplicationAuthentication::factory()->create([
        'application_id' => $application->getKey(),
    ]);
    $secret = Secret::factory()->create([
        'value' => EncryptedSecretValue::encrypt('secret value'),
    ]);
    $initialSubmissionCount = ApplicationSubmission::query()
        ->where('application_id', $application->getKey())
        ->count();

    expect($authentication->exists)->toBeTrue()
        ->and($secret->related_id)->toBeNull()
        ->and($initialSubmissionCount)->toBeGreaterThan(0);

    $processSubmissionField = app(ProcessSubmissionField::class);

    app()->instance(ProcessSubmissionField::class, new class ($processSubmissionField, $secret->getKey()) extends ProcessSubmissionField {
        public function __construct(
            private readonly ProcessSubmissionField $processSubmissionField,
            private readonly string $secretId,
        ) {}

        /**
         * @param array<string, string> $fields
         */
        public function __invoke(Submission $submission, string $fieldId, mixed $response, array $fields): void
        {
            ($this->processSubmissionField)($submission, $fieldId, $response, $fields);

            app(AttachSubmissionSecret::class)(
                $submission,
                $submission->fields()->firstOrFail()->pivot,
                $this->secretId,
            );

            throw new RuntimeException('Simulated failure after attaching the secret.');
        }
    });

    $processedJobs = [];
    Event::listen(JobProcessing::class, function (JobProcessing $event) use (&$processedJobs): void {
        $processedJobs[] = $event->job->resolveName();
    });
    Exceptions::fake();

    postJson(URL::signedRoute(
        name: 'widgets.applications.api.submit',
        parameters: ['application' => $application, 'authentication' => $authentication],
    ), [
        $field->getKey() => $secret->getKey(),
    ])->assertServerError();

    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Simulated failure after attaching the secret.');

    expect($processedJobs)->not->toContain(NotifySubscribersOfApplicationSubmission::class);

    expect(ApplicationAuthentication::query()->whereKey($authentication->getKey())->exists())->toBeTrue()
        ->and(ApplicationSubmission::query()->where('application_id', $application->getKey())->count())->toBe($initialSubmissionCount)
        ->and($secret->refresh()->related_id)->toBeNull()
        ->and(Crypt::decryptString($secret->refresh()->value))->toBe('secret value');
});

test('preview endpoint returns a populated schema for an application', function (): void {
    seed(ApplicationSubmissionStateSeeder::class);

    $settings = app(LicenseSettings::class);

    $settings->data->addons->onlineAdmissions = true;

    $settings->save();

    asSuperAdmin();

    $application = Application::factory()->create();

    expect($application->fields()->count())->toBeGreaterThan(0);

    $response = get(route('applications.api.preview', ['application' => $application]))
        ->assertSuccessful();

    expect($response->json('schema.children'))->toBeArray()->not->toBeEmpty();
});

test('preview renders the application fields', function (): void {
    seed(ApplicationSubmissionStateSeeder::class);

    $settings = app(LicenseSettings::class);

    $settings->data->addons->onlineAdmissions = true;

    $settings->save();

    asSuperAdmin();

    $application = Application::factory()->create();

    $application->fields()->delete();

    $firstName = $application->fields()->create([
        'label' => 'What is your first name?',
        'type' => 'text_input',
        'is_required' => true,
        'config' => [],
    ]);

    $aboutYou = $application->fields()->create([
        'label' => 'Tell us about yourself',
        'type' => 'text_area',
        'is_required' => false,
        'config' => [],
    ]);

    $block = fn (ApplicationField $field): array => [
        'type' => 'customBlock',
        'attrs' => [
            'config' => [
                'fieldId' => $field->id,
                'label' => $field->label,
                'isRequired' => $field->is_required,
            ],
            'id' => $field->type,
        ],
    ];

    $application->content = [
        'type' => 'doc',
        'content' => [$block($firstName), $block($aboutYou)],
    ];

    $application->save();

    get(route('applications.api.preview', ['application' => $application]))
        ->assertSuccessful()
        ->assertJsonFragment(['label' => 'What is your first name?'])
        ->assertJsonFragment(['label' => 'Tell us about yourself']);
});

test('authenticate locks out after too many invalid code attempts', function (): void {
    withoutMiddleware([EnsureSubmissibleIsEmbeddableAndAuthorized::class]);

    seed(ApplicationSubmissionStateSeeder::class);

    $settings = app(LicenseSettings::class);
    $settings->data->addons->onlineAdmissions = true;
    $settings->save();

    $application = Application::factory()->create();

    $code = '123456';

    $authentication = ApplicationAuthentication::factory()->create([
        'application_id' => $application->id,
        'code' => Hash::make($code),
    ]);

    $invalidUrl = URL::signedRoute(
        name: 'widgets.applications.api.authenticate',
        parameters: ['application' => $application, 'authentication' => $authentication, 'code' => '654321'],
    );

    for ($attempt = 0; $attempt < AuthenticationCodeRateLimiter::MAX_ATTEMPTS; $attempt++) {
        postJson($invalidUrl)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code' => 'The provided code is invalid.']);
    }

    // Once locked out, even the correct code must be rejected.
    postJson(URL::signedRoute(
        name: 'widgets.applications.api.authenticate',
        parameters: ['application' => $application, 'authentication' => $authentication, 'code' => $code],
    ))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['code' => 'Too many invalid attempts. Please request a new code.']);
});

test('authenticate resets the attempt counter after a successful authentication', function (): void {
    withoutMiddleware([EnsureSubmissibleIsEmbeddableAndAuthorized::class]);

    seed(ApplicationSubmissionStateSeeder::class);

    $settings = app(LicenseSettings::class);
    $settings->data->addons->onlineAdmissions = true;
    $settings->save();

    $application = Application::factory()->create();

    $code = '123456';

    $authentication = ApplicationAuthentication::factory()->create([
        'application_id' => $application->id,
        'code' => Hash::make($code),
    ]);

    $invalidUrl = URL::signedRoute(
        name: 'widgets.applications.api.authenticate',
        parameters: ['application' => $application, 'authentication' => $authentication, 'code' => '654321'],
    );

    foreach (range(1, AuthenticationCodeRateLimiter::MAX_ATTEMPTS - 1) as $attempt) {
        postJson($invalidUrl)->assertStatus(422);
    }

    postJson(URL::signedRoute(
        name: 'widgets.applications.api.authenticate',
        parameters: ['application' => $application, 'authentication' => $authentication, 'code' => $code],
    ))->assertSuccessful();

    // The successful attempt cleared the counter, so a subsequent wrong code is treated as a fresh attempt rather than a lockout.
    postJson($invalidUrl)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['code' => 'The provided code is invalid.']);
});

test('request-authentication throttles repeated code requests for the same target', function (): void {
    withoutMiddleware([EnsureSubmissibleIsEmbeddableAndAuthorized::class]);

    seed(ApplicationSubmissionStateSeeder::class);

    $settings = app(LicenseSettings::class);
    $settings->data->addons->onlineAdmissions = true;
    $settings->save();

    $application = Application::factory()->create();
    $prospect = Prospect::factory()->create();
    $email = $prospect->primaryEmailAddress->address;

    postJson(URL::signedRoute(
        name: 'widgets.applications.api.request-authentication',
        parameters: ['application' => $application, 'email' => $email],
    ))->assertSuccessful();

    postJson(URL::signedRoute(
        name: 'widgets.applications.api.request-authentication',
        parameters: ['application' => $application, 'email' => $email],
    ))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email']);
});

test('request-authentication invalidates prior codes for the same target', function (): void {
    withoutMiddleware([EnsureSubmissibleIsEmbeddableAndAuthorized::class]);

    seed(ApplicationSubmissionStateSeeder::class);

    $settings = app(LicenseSettings::class);
    $settings->data->addons->onlineAdmissions = true;
    $settings->save();

    $application = Application::factory()->create();
    $prospect = Prospect::factory()->create();
    $email = $prospect->primaryEmailAddress->address;

    postJson(URL::signedRoute(
        name: 'widgets.applications.api.request-authentication',
        parameters: ['application' => $application, 'email' => $email],
    ))->assertSuccessful();

    $firstId = ApplicationAuthentication::query()
        ->whereMorphedTo('author', $prospect)
        ->where('application_id', $application->id)
        ->value('id');

    expect($firstId)->not->toBeNull();

    // Clear the per-target mint cooldown so a second request is allowed.
    RateLimiter::clear(app(AuthenticationCodeRateLimiter::class)->codeRequestKey($prospect, 'application:' . $application->id));

    postJson(URL::signedRoute(
        name: 'widgets.applications.api.request-authentication',
        parameters: ['application' => $application, 'email' => $email],
    ))->assertSuccessful();

    $records = ApplicationAuthentication::query()
        ->whereMorphedTo('author', $prospect)
        ->where('application_id', $application->id)
        ->get();

    expect($records)->toHaveCount(1);
    expect($records->first()->id)->not->toBe($firstId);
});

test('completing a requested submission fires ApplicationSubmissionCreated and reuses the pending record', function (): void {
    withoutMiddleware([EnsureSubmissibleIsEmbeddableAndAuthorized::class]);

    seed(ApplicationSubmissionStateSeeder::class);

    $settings = app(LicenseSettings::class);

    $settings->data->addons->onlineAdmissions = true;

    $settings->save();

    Event::fake(ApplicationSubmissionCreated::class);

    $application = Application::factory()->create();

    $application->content = [];

    $application->save();

    $application->fields()->delete();

    $prospect = Prospect::factory()->create();

    $requestedSubmission = ApplicationSubmission::factory()->create([
        'application_id' => $application->id,
        'author_type' => $prospect->getMorphClass(),
        'author_id' => $prospect->getKey(),
        'submitted_at' => null,
    ]);

    $authorization = ApplicationAuthentication::factory()->create([
        'application_id' => $application->id,
        'author_type' => $prospect->getMorphClass(),
        'author_id' => $prospect->getKey(),
    ]);

    post(URL::signedRoute(
        name: 'widgets.applications.api.submit',
        parameters: ['application' => $application, 'authentication' => $authorization],
    ))
        ->assertSuccessful();

    expect(
        ApplicationSubmission::query()
            ->where('application_id', $application->id)
            ->whereMorphedTo('author', $prospect)
            ->count()
    )->toBe(1);

    expect($requestedSubmission->refresh()->submitted_at)->not->toBeNull();

    Event::assertDispatched(
        event: ApplicationSubmissionCreated::class,
        callback: fn (ApplicationSubmissionCreated $event) => $event->submission->is($requestedSubmission)
    );
});

test('submit sends the email auto reply to the author once when it is enabled', function (): void {
    withoutMiddleware([EnsureSubmissibleIsEmbeddableAndAuthorized::class]);

    seed(ApplicationSubmissionStateSeeder::class);

    Notification::fake();

    $application = Application::factory()->create();
    $application->content = [];
    $application->save();
    $application->fields()->delete();
    $application->emailAutoReply()->firstOrFail()->update(['is_enabled' => true]);

    $authentication = ApplicationAuthentication::factory()->create([
        'application_id' => $application->id,
    ]);
    $author = $authentication->author;
    assert($author instanceof Student || $author instanceof Prospect);

    Notification::assertNotSentTo($author, ApplicationSubmissionAutoReplyNotification::class);

    post(URL::signedRoute(
        name: 'widgets.applications.api.submit',
        parameters: ['application' => $application, 'authentication' => $authentication],
    ))
        ->assertSuccessful();

    Notification::assertSentToTimes($author, ApplicationSubmissionAutoReplyNotification::class, 1);
});

describe('prospect registration', function (): void {
    $email = 'new.prospect@example.com';

    $registrationData = fn (array $overrides = []): array => [
        'email' => $email,
        'first_name' => 'Jane',
        'last_name' => 'Smith',
        ...$overrides,
    ];

    $registerProspect = fn (Application $application, array $data): TestResponse => postJson(URL::signedRoute(
        name: 'widgets.applications.api.register-prospect',
        parameters: ['application' => $application],
    ), $data);

    beforeEach(function (): void {
        withoutMiddleware([EnsureSubmissibleIsEmbeddableAndAuthorized::class]);

        seed([ApplicationSubmissionStateSeeder::class, ProspectStatusSeeder::class, ProspectSourceSeeder::class]);

        Notification::fake();
    });

    it('registers a prospect without a phone number when no `mobile` is given', function (array $mobile) use ($email, $registrationData, $registerProspect): void {
        $application = Application::factory()->create();

        expect(Prospect::query()->whereRelation('emailAddresses', 'address', $email)->exists())->toBeFalse();

        $registerProspect($application, $registrationData($mobile))->assertSuccessful();

        $prospect = Prospect::query()->whereRelation('emailAddresses', 'address', $email)->sole();

        expect($prospect->phoneNumbers()->count())->toBe(0)
            ->and($prospect->primary_phone_id)->toBeNull();
    })->with([
        'mobile missing' => [[]],
        'mobile empty' => [['mobile' => '']],
    ]);

    it('registers a prospect with `mobile` as its primary phone number', function () use ($email, $registrationData, $registerProspect): void {
        $application = Application::factory()->create();

        $registerProspect($application, $registrationData(['mobile' => '+14155552671']))->assertSuccessful();

        $prospect = Prospect::query()->whereRelation('emailAddresses', 'address', $email)->sole();

        expect($prospect->phoneNumbers()->count())->toBe(1)
            ->and($prospect->primaryPhoneNumber->number)->toBe('+14155552671')
            ->and($prospect->primaryPhoneNumber->type)->toBe('Mobile');
    });

    it('does not register a prospect with a `mobile` that is not in E.164 format', function () use ($email, $registrationData, $registerProspect): void {
        $application = Application::factory()->create();

        $registerProspect($application, $registrationData(['mobile' => '555-1234']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mobile']);

        expect(Prospect::query()->whereRelation('emailAddresses', 'address', $email)->exists())->toBeFalse();
    });
});
