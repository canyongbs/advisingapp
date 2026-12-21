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
use AdvisingApp\Ai\Jobs\Advisors\SendAdvisorMessage;
use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Ai\Models\AiThread;
use AdvisingApp\Authorization\Enums\LicenseType;
use App\Features\EmployeeAdvisorEmbedFeature;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

use function Pest\Laravel\withHeader;

beforeEach(function (): void {
    EmployeeAdvisorEmbedFeature::activate();

    withHeader('Origin', 'https://intranet.example.edu');
});

$permittedUser = fn (): User => user(
    licenses: LicenseType::ConversationalAi,
    permissions: ['assistant.view-any', 'assistant.*.view'],
);

/**
 * @param array<string, mixed> $data
 */
$sendMessage = fn (User $user, AiAssistant $advisor, array $data) => withHeader('Authorization', 'Bearer ' . app(IssueEmployeeAdvisorEmbedTokens::class)($user, $advisor)['access_token']->plainTextToken)
    ->postJson(route('widgets.ai.employee-advisors.api.messages.send', ['advisor' => $advisor]), $data);

it('sends the message to the user\'s thread', function () use ($permittedUser, $sendMessage): void {
    Queue::fake([SendAdvisorMessage::class]);

    $user = $permittedUser();
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $thread = AiThread::factory()->for($advisor, 'assistant')->for($user)->create();

    $sendMessage($user, $advisor, ['thread_id' => $thread->getKey(), 'content' => 'What is the PTO policy?'])
        ->assertSuccessful();

    Queue::assertPushed(
        SendAdvisorMessage::class,
        fn (SendAdvisorMessage $job): bool => (fn (): bool => $this->thread->is($thread) && ($this->content === 'What is the PTO policy?'))->call($job),
    );
});

it('does not send a message to a thread that is not the user\'s thread with the advisor', function (Closure $makeThread) use ($permittedUser, $sendMessage): void {
    Queue::fake([SendAdvisorMessage::class]);

    $user = $permittedUser();
    $advisor = AiAssistant::factory()->embedEnabled()->create();

    $sendMessage($user, $advisor, ['thread_id' => $makeThread($user, $advisor)->getKey(), 'content' => 'Hello'])
        ->assertNotFound();

    Queue::assertNothingPushed();
})->with([
    'another user\'s thread' => fn (User $user, AiAssistant $advisor): AiThread => AiThread::factory()->for($advisor, 'assistant')->create(),
    'the user\'s thread with another advisor' => fn (User $user, AiAssistant $advisor): AiThread => AiThread::factory()->for($user)->create(),
]);

it('does not send a message to a locked thread', function () use ($permittedUser, $sendMessage): void {
    Queue::fake([SendAdvisorMessage::class]);

    $user = $permittedUser();
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $thread = AiThread::factory()->for($advisor, 'assistant')->for($user)->create(['locked_at' => now()]);

    $sendMessage($user, $advisor, ['thread_id' => $thread->getKey(), 'content' => 'Hello'])
        ->assertServiceUnavailable()
        ->assertJson(['isThreadLocked' => true]);

    Queue::assertNothingPushed();
});

it('validates the inputs', function (array $data, array $errors) use ($permittedUser, $sendMessage): void {
    Queue::fake([SendAdvisorMessage::class]);

    $sendMessage($permittedUser(), AiAssistant::factory()->embedEnabled()->create(), $data)
        ->assertJsonValidationErrors($errors);

    Queue::assertNothingPushed();
})->with([
    'content required' => [['thread_id' => '9a1b2c3d-0000-4000-8000-000000000000'], ['content' => 'required']],
    'content max' => [['thread_id' => '9a1b2c3d-0000-4000-8000-000000000000', 'content' => Str::repeat('a', 25001)], ['content' => 'greater than 25000 characters']],
    'thread_id required' => [['content' => 'Hello'], ['thread_id' => 'required']],
    'thread_id uuid' => [['content' => 'Hello', 'thread_id' => 'not-a-uuid'], ['thread_id' => 'must be a valid UUID']],
]);
