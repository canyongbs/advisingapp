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

use AdvisingApp\Ai\Actions\IssueEmployeeAdvisorEmbedTokens;
use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Ai\Support\EmployeeAdvisorRefreshTokenCookie;
use AdvisingApp\Authorization\Enums\LicenseType;
use App\Features\EmployeeAdvisorEmbedFeature;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\options;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withCookie;
use function Pest\Laravel\withHeader;

beforeEach(function (): void {
    EmployeeAdvisorEmbedFeature::activate();

    withHeader('Origin', 'https://intranet.example.edu');
});

$entryUrl = fn (AiAssistant $advisor): string => route('widgets.ai.employee-advisors.api.entry', ['advisor' => $advisor]);

it('returns the advisor and the sign-in URLs', function () use ($entryUrl): void {
    $advisor = AiAssistant::factory()->embedEnabled()->create([
        'name' => 'HR Advisor',
        'description' => 'Answers questions about HR policies.',
    ]);

    postJson($entryUrl($advisor))
        ->assertSuccessful()
        ->assertJsonMissingPath('access_token')
        ->assertExactJson([
            'authorize_url' => route('ai.employee-advisors.embed.authorize', ['advisor' => $advisor]),
            'sign_in_url' => route('widgets.ai.employee-advisors.api.authentication.sign-in', ['advisor' => $advisor]),
            'refresh_url' => route('widgets.ai.employee-advisors.api.authentication.refresh', ['advisor' => $advisor]),
            'start_thread_url' => route('widgets.ai.employee-advisors.api.threads.start', ['advisor' => $advisor]),
            'send_message_url' => route('widgets.ai.employee-advisors.api.messages.send', ['advisor' => $advisor]),
            'retry_message_url' => route('widgets.ai.employee-advisors.api.messages.retry', ['advisor' => $advisor]),
            'websockets_config' => [
                ...config('filament.broadcasting.echo'),
                'authEndpoint' => route('widgets.ai.employee-advisors.api.broadcasting.auth', ['advisor' => $advisor]),
            ],
            'advisor' => [
                'name' => 'HR Advisor',
                'description' => 'Answers questions about HR policies.',
                'avatar_url' => null,
            ],
        ])
        ->assertHeader('Access-Control-Allow-Origin', 'https://intranet.example.edu')
        ->assertHeader('Access-Control-Allow-Credentials', 'true');
});

it('restores the sign-in from a valid refresh token cookie', function () use ($entryUrl): void {
    $user = user(
        licenses: LicenseType::ConversationalAi,
        permissions: ['assistant.view-any', 'assistant.*.view'],
    );
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $tokens = app(IssueEmployeeAdvisorEmbedTokens::class)($user, $advisor);

    $response = withCookie(EmployeeAdvisorRefreshTokenCookie::NAME, $tokens['refresh_token']->plainTextToken)
        ->withCredentials()
        ->postJson($entryUrl($advisor))
        ->assertSuccessful()
        ->assertCookie(EmployeeAdvisorRefreshTokenCookie::NAME)
        ->assertJsonPath('user_id', $user->getKey());

    expect(PersonalAccessToken::findToken($response->json('access_token'))?->tokenable?->is($user))->toBeTrue()
        ->and($response->getCookie(EmployeeAdvisorRefreshTokenCookie::NAME)?->getPath())->toBe("/widgets/ai/employee-advisors/api/{$advisor->getKey()}");
});

it('returns the advisor without signing in when the refresh token cannot be refreshed', function () use ($entryUrl): void {
    withCookie(EmployeeAdvisorRefreshTokenCookie::NAME, '1|not-a-real-token')
        ->withCredentials()
        ->postJson($entryUrl(AiAssistant::factory()->embedEnabled()->create()))
        ->assertSuccessful()
        ->assertJsonMissingPath('access_token')
        ->assertCookieMissing(EmployeeAdvisorRefreshTokenCookie::NAME);
});

it('rejects a website that is not authorized for the advisor', function (string $origin) use ($entryUrl): void {
    $advisor = AiAssistant::factory()->embedEnabled()->create();

    withHeader('Origin', $origin)
        ->postJson($entryUrl($advisor))
        ->assertForbidden()
        ->assertHeaderMissing('Access-Control-Allow-Origin');
})->with([
    'unauthorized domain' => ['https://elsewhere.example.com'],
    'authorized domain over http' => ['http://intranet.example.edu'],
]);

it('rejects an advisor that cannot be embedded', function (array $attributes) use ($entryUrl): void {
    $advisor = AiAssistant::factory()->embedEnabled()->create($attributes);

    postJson($entryUrl($advisor))
        ->assertUnprocessable()
        ->assertJson(['embed_enabled' => false]);
})->with([
    'embed disabled' => [['is_embed_enabled' => false]],
    'default advisor' => [['is_default' => true]],
    'archived advisor' => [['archived_at' => now()]],
]);

it('is not found, and does not use the refresh token, when the `EmployeeAdvisorEmbedFeature` flag is inactive', function () use ($entryUrl): void {
    $user = user(
        licenses: LicenseType::ConversationalAi,
        permissions: ['assistant.view-any', 'assistant.*.view'],
    );
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $tokens = app(IssueEmployeeAdvisorEmbedTokens::class)($user, $advisor);

    EmployeeAdvisorEmbedFeature::deactivate();

    withCookie(EmployeeAdvisorRefreshTokenCookie::NAME, $tokens['refresh_token']->plainTextToken)
        ->withCredentials()
        ->postJson($entryUrl($advisor))
        ->assertNotFound()
        ->assertHeaderMissing('Access-Control-Allow-Origin')
        ->assertCookieMissing(EmployeeAdvisorRefreshTokenCookie::NAME);

    expect(PersonalAccessToken::findToken($tokens['refresh_token']->plainTextToken))->not->toBeNull()
        ->and($user->tokens()->count())->toBe(2);
});

it('fails preflight requests when the `EmployeeAdvisorEmbedFeature` flag is inactive', function () use ($entryUrl): void {
    EmployeeAdvisorEmbedFeature::deactivate();

    options($entryUrl(AiAssistant::factory()->embedEnabled()->create()), headers: [
        'Origin' => 'https://intranet.example.edu',
        'Access-Control-Request-Method' => 'POST',
    ])
        ->assertNotFound()
        ->assertHeaderMissing('Access-Control-Allow-Origin');
});
