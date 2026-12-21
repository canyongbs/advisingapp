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

use App\Support\Ecs\EcsServiceState;
use Carbon\CarbonImmutable;

$stateWithDeployments = fn (array $deploymentsCreatedAt, array $failedDeploymentIds = []): EcsServiceState => new EcsServiceState('ecs-svc/primary', 2, 2, 2, 2, 2, $deploymentsCreatedAt, array_values($failedDeploymentIds));

it('counts a deployment as replaced only when it was created before the primary one, or failed', function (array $deploymentsCreatedAt, array $failedDeploymentIds, string $deploymentId, bool $hasReplaced) use ($stateWithDeployments): void {
    expect($stateWithDeployments($deploymentsCreatedAt, $failedDeploymentIds)->hasReplaced($deploymentId))->toBe($hasReplaced);
})->with([
    'an older deployment' => fn (): array => [['ecs-svc/primary' => CarbonImmutable::now(), 'ecs-svc/task' => CarbonImmutable::now()->subHour()], [], 'ecs-svc/task', true],
    'a newer deployment that failed, rolled back to an older one' => fn (): array => [['ecs-svc/primary' => CarbonImmutable::now()->subHour(), 'ecs-svc/task' => CarbonImmutable::now()], ['ecs-svc/task'], 'ecs-svc/task', true],
    'the primary deployment itself' => fn (): array => [['ecs-svc/primary' => CarbonImmutable::now()], [], 'ecs-svc/primary', false],
    'a newer deployment, read before it became primary' => fn (): array => [['ecs-svc/primary' => CarbonImmutable::now()->subHour(), 'ecs-svc/task' => CarbonImmutable::now()], [], 'ecs-svc/task', false],
    'a deployment not listed' => fn (): array => [['ecs-svc/primary' => CarbonImmutable::now()], [], 'ecs-svc/task', false],
    'a primary deployment without a creation time' => fn (): array => [['ecs-svc/task' => CarbonImmutable::now()->subHour()], [], 'ecs-svc/task', false],
]);

it('counts the replacements as running once every task of the primary deployment is', function (int $serviceDesiredCount, int $desiredCount, int $runningCount, bool $areRunning): void {
    expect((new EcsServiceState('ecs-svc/primary', 2, $serviceDesiredCount, 2, $desiredCount, $runningCount, [], []))->areReplacementsRunning())->toBe($areRunning);
})->with([
    'none running yet' => [2, 2, 0, false],
    'some running' => [2, 2, 1, false],
    'all running' => [2, 2, 2, true],
    'a new deployment reporting no tasks yet while the service wants some' => [2, 0, 0, false],
    'a service scaled to none' => [0, 0, 0, true],
]);
