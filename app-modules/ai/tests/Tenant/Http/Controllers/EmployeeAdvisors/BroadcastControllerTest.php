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
use AdvisingApp\Ai\Models\AiThread;
use AdvisingApp\Authorization\Enums\LicenseType;
use App\Features\EmployeeAdvisorEmbedFeature;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

use function Pest\Laravel\withHeader;

beforeEach(function (): void {
    EmployeeAdvisorEmbedFeature::activate();

    withHeader('Origin', 'https://intranet.example.edu');
});

$permittedUser = fn (): User => user(
    licenses: LicenseType::ConversationalAi,
    permissions: ['assistant.view-any', 'assistant.*.view'],
);

$authorizeChannel = fn (User $user, AiAssistant $advisor, string $channelName) => withHeader('Authorization', 'Bearer ' . app(IssueEmployeeAdvisorEmbedTokens::class)($user, $advisor)['access_token']->plainTextToken)
    ->postJson(route('widgets.ai.employee-advisors.api.broadcasting.auth', ['advisor' => $advisor]), [
        'socket_id' => '1234.5678',
        'channel_name' => $channelName,
    ]);

it('authorizes the user\'s thread with the advisor', function () use ($permittedUser, $authorizeChannel): void {
    $user = $permittedUser();
    $advisor = AiAssistant::factory()->embedEnabled()->create();
    $thread = AiThread::factory()->for($advisor, 'assistant')->for($user)->create();

    Broadcast::shouldReceive('auth')->once()->andReturn(['auth' => 'signature']);

    $authorizeChannel($user, $advisor, "private-advisor-thread-{$thread->getKey()}")
        ->assertSuccessful()
        ->assertExactJson(['auth' => 'signature']);
});

it('does not authorize any other channel', function (Closure $makeChannelName) use ($permittedUser, $authorizeChannel): void {
    $user = $permittedUser();
    $advisor = AiAssistant::factory()->embedEnabled()->create();

    Broadcast::shouldReceive('auth')->never();

    $authorizeChannel($user, $advisor, $makeChannelName($user, $advisor))
        ->assertForbidden();
})->with([
    'the user\'s notifications' => fn (User $user, AiAssistant $advisor): string => "private-App.Models.User.{$user->getKey()}",
    'another user\'s thread' => fn (User $user, AiAssistant $advisor): string => 'private-advisor-thread-' . AiThread::factory()->for($advisor, 'assistant')->create()->getKey(),
    'the user\'s thread with another advisor' => fn (User $user, AiAssistant $advisor): string => 'private-advisor-thread-' . AiThread::factory()->for($user)->create()->getKey(),
    'a thread ID that is not a UUID' => fn (User $user, AiAssistant $advisor): string => 'private-advisor-thread-not-a-uuid',
]);
