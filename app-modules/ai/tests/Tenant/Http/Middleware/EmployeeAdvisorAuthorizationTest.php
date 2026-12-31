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
use AdvisingApp\Ai\Jobs\Advisors\RetryAdvisorMessage;
use AdvisingApp\Ai\Jobs\Advisors\SendAdvisorMessage;
use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Ai\Models\AiThread;
use AdvisingApp\Ai\Support\EmployeeAdvisorTokenAbility;
use AdvisingApp\Authorization\Enums\LicenseType;
use AdvisingApp\Authorization\Enums\TokenAbility;
use AdvisingApp\Consent\Models\ConsentAgreement;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\withHeader;
use function Pest\Laravel\withToken;
use function Tests\withAiConsent;

beforeEach(function (): void {
    withHeader('Origin', 'https://intranet.example.edu');
});

$permittedUser = fn (): User => withAiConsent(user(
    licenses: LicenseType::ConversationalAi,
    permissions: ['assistant.view-any', 'assistant.*.view'],
));

$startThreadUrl = fn (AiAssistant $advisor): string => route('widgets.ai.employee-advisors.api.threads.start', ['advisor' => $advisor]);

it('authenticates the user for the request with a valid access token', function () use ($permittedUser, $startThreadUrl): void {
    $user = $permittedUser();
    $advisor = AiAssistant::factory()->embedEnabled()->create();

    withToken(app(IssueEmployeeAdvisorEmbedTokens::class)($user, $advisor)['access_token']->plainTextToken)
        ->postJson($startThreadUrl($advisor))
        ->assertSuccessful();

    expect(auth()->guard('web')->user()?->is($user))->toBeTrue();
});

it('is unauthorized without a valid access token', function (Closure $makeAccessToken) use ($startThreadUrl): void {
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $accessToken = $makeAccessToken($advisor);

    ($accessToken ? withToken($accessToken) : withHeader('Origin', 'https://intranet.example.edu'))
        ->postJson($startThreadUrl($advisor))
        ->assertUnauthorized()
        ->assertExactJson(['error' => 'Unauthorized']);

    expect(auth()->guard('web')->check())->toBeFalse();
})->with([
    'missing' => fn (AiAssistant $advisor): ?string => null,
    'unknown' => fn (AiAssistant $advisor): string => '1|not-a-real-token',
    'with an ID that is not a number' => fn (AiAssistant $advisor): string => 'abc|not-a-real-token',
    'with an ID that is out of range' => fn (AiAssistant $advisor): string => '99999999999999999999|not-a-real-token',
    'expired' => fn (AiAssistant $advisor): string => $permittedUser()
        ->createToken(IssueEmployeeAdvisorEmbedTokens::ACCESS_TOKEN_NAME, [TokenAbility::AccessEmployeeAdvisorApi, EmployeeAdvisorTokenAbility::forAdvisor($advisor)], now()->subMinute())
        ->plainTextToken,
    'a refresh token' => fn (AiAssistant $advisor): string => app(IssueEmployeeAdvisorEmbedTokens::class)($permittedUser(), $advisor)['refresh_token']->plainTextToken,
    'issued for another advisor' => fn (AiAssistant $advisor): string => app(IssueEmployeeAdvisorEmbedTokens::class)($permittedUser(), AiAssistant::factory()->embedEnabled()->create())['access_token']->plainTextToken,
    'a Customer Advisor access token' => fn (AiAssistant $advisor): string => Student::factory()->create()
        ->createToken('customer_advisor_access_token', [TokenAbility::AccessCustomerAdvisorApi], now()->addMinutes(15))
        ->plainTextToken,
    'not owned by a user' => fn (AiAssistant $advisor): string => Student::factory()->create()
        ->createToken(IssueEmployeeAdvisorEmbedTokens::ACCESS_TOKEN_NAME, [TokenAbility::AccessEmployeeAdvisorApi, EmployeeAdvisorTokenAbility::forAdvisor($advisor)], now()->addMinutes(15))
        ->plainTextToken,
]);

it('is forbidden for a user who can no longer use the advisor', function () use ($startThreadUrl): void {
    $user = user(permissions: ['assistant.view-any', 'assistant.*.view']);
    $advisor = AiAssistant::factory()->embedEnabled()->create();

    withToken(app(IssueEmployeeAdvisorEmbedTokens::class)($user, $advisor)['access_token']->plainTextToken)
        ->postJson($startThreadUrl($advisor))
        ->assertForbidden();

    expect(auth()->guard('web')->check())->toBeFalse();
});

it('is forbidden for a confidential advisor the user has not been given access to', function () use ($permittedUser, $startThreadUrl): void {
    $advisor = AiAssistant::factory()->embedEnabled()->create(['is_confidential' => true]);

    withToken(app(IssueEmployeeAdvisorEmbedTokens::class)($permittedUser(), $advisor)['access_token']->plainTextToken)
        ->postJson($startThreadUrl($advisor))
        ->assertForbidden();
});

it('is unauthorized for a user who has not accepted the AI consent agreement', function (string $route): void {
    Queue::fake([SendAdvisorMessage::class, RetryAdvisorMessage::class]);

    $user = user(licenses: LicenseType::ConversationalAi, permissions: ['assistant.view-any', 'assistant.*.view']);
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $thread = AiThread::factory()->for($advisor, 'assistant')->for($user)->create();
    ConsentAgreement::factory()->azureOpenAi()->create();

    withToken(app(IssueEmployeeAdvisorEmbedTokens::class)($user, $advisor)['access_token']->plainTextToken)
        ->postJson(route("widgets.ai.employee-advisors.api.{$route}", ['advisor' => $advisor]), [
            'thread_id' => $thread->getKey(),
            'content' => 'Hello',
            'socket_id' => '1234.5678',
            'channel_name' => "private-advisor-thread-{$thread->getKey()}",
        ])
        ->assertUnauthorized()
        ->assertExactJson(['error' => 'Unauthorized']);

    expect(auth()->guard('web')->check())->toBeFalse()
        ->and($user->aiThreads()->count())->toBe(1);

    Queue::assertNothingPushed();
})->with([
    'starting a thread' => 'threads.start',
    'sending a message' => 'messages.send',
    'retrying a message' => 'messages.retry',
    'listening to a thread' => 'broadcasting.auth',
]);

it('is unauthorized once the AI consent agreement the user accepted has been edited', function () use ($permittedUser, $startThreadUrl): void {
    $user = $permittedUser();
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $accessToken = app(IssueEmployeeAdvisorEmbedTokens::class)($user, $advisor)['access_token']->plainTextToken;

    withToken($accessToken)->postJson($startThreadUrl($advisor))->assertSuccessful();

    ConsentAgreement::query()->sole()->update(['body' => 'These are the new terms.']);

    withToken($accessToken)->postJson($startThreadUrl($advisor))->assertUnauthorized();
});
