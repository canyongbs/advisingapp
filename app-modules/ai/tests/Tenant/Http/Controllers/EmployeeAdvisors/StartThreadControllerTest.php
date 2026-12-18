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

use function Pest\Laravel\withHeader;

beforeEach(function (): void {
    EmployeeAdvisorEmbedFeature::activate();

    withHeader('Origin', 'https://intranet.example.edu');
});

$permittedUser = fn (): User => user(
    licenses: LicenseType::ConversationalAi,
    permissions: ['assistant.view-any', 'assistant.*.view'],
);

$startThread = fn (User $user, AiAssistant $advisor) => withHeader('Authorization', 'Bearer ' . app(IssueEmployeeAdvisorEmbedTokens::class)($user, $advisor)['access_token']->plainTextToken)
    ->postJson(route('widgets.ai.employee-advisors.api.threads.start', ['advisor' => $advisor]));

it('starts a thread for the user with the advisor', function () use ($permittedUser, $startThread): void {
    $user = $permittedUser();
    $advisor = AiAssistant::factory()->embedEnabled()->create();

    expect($user->aiThreads()->count())->toBe(0);

    $response = $startThread($user, $advisor)->assertSuccessful();

    $thread = AiThread::query()->findOrFail($response->json('thread_id'));

    expect($thread->user->is($user))->toBeTrue()
        ->and($thread->assistant->is($advisor))->toBeTrue()
        ->and($thread->is_preview)->toBeFalsy();
});

it('reuses the user\'s empty thread with the advisor', function () use ($permittedUser, $startThread): void {
    $user = $permittedUser();
    $advisor = AiAssistant::factory()->embedEnabled()->create();

    $firstThreadId = $startThread($user, $advisor)->json('thread_id');

    expect($startThread($user, $advisor)->json('thread_id'))->toBe($firstThreadId)
        ->and($user->aiThreads()->count())->toBe(1);
});
