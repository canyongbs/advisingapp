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

$stateWithDeployments = fn (array $deploymentsCreatedAt, array $failedDeploymentIds = []): EcsServiceState => new EcsServiceState(
    primaryDeploymentId: 'ecs-svc/primary',
    deploymentCount: 2,
    desiredCount: 2,
    runningCount: 2,
    pendingCount: 0,
    maximumPercent: 200,
    primaryDesiredCount: 2,
    primaryRunningCount: 2,
    deploymentsCreatedAt: $deploymentsCreatedAt,
    failedDeploymentIds: array_values($failedDeploymentIds),
);

/**
 * A rollout from `ecs-svc/oldest` to `ecs-svc/older`, overtaken by `ecs-svc/primary`, on a service that wants 2 tasks.
 *
 * @param list<string> $failedDeploymentIds
 */
$rollout = fn (int $runningCount, int $pendingCount = 0, int $primaryRunningCount = 0, ?int $maximumPercent = 200, array $failedDeploymentIds = []): EcsServiceState => new EcsServiceState(
    primaryDeploymentId: 'ecs-svc/primary',
    deploymentCount: 3,
    desiredCount: 2,
    runningCount: $runningCount,
    pendingCount: $pendingCount,
    maximumPercent: $maximumPercent,
    primaryDesiredCount: 2,
    primaryRunningCount: $primaryRunningCount,
    deploymentsCreatedAt: [
        'ecs-svc/oldest' => CarbonImmutable::now()->subDay(),
        'ecs-svc/older' => CarbonImmutable::now()->subHour(),
        'ecs-svc/primary' => CarbonImmutable::now(),
    ],
    failedDeploymentIds: array_values($failedDeploymentIds),
);

it('counts a deployment as replaced only when it was created before the primary one, or failed', function (array $deploymentsCreatedAt, array $failedDeploymentIds, string $deploymentId, bool $hasReplaced) use ($stateWithDeployments): void {
    expect($stateWithDeployments($deploymentsCreatedAt, $failedDeploymentIds)->hasReplaced($deploymentId))->toBe($hasReplaced);
})->with([
    'an older deployment' => fn (): array => [['ecs-svc/primary' => CarbonImmutable::now(), 'ecs-svc/task' => CarbonImmutable::now()->subHour()], [], 'ecs-svc/task', true],
    'a newer deployment that failed, rolled back to an older one' => fn (): array => [['ecs-svc/primary' => CarbonImmutable::now()->subHour(), 'ecs-svc/task' => CarbonImmutable::now()], ['ecs-svc/task'], 'ecs-svc/task', true],
    'the primary deployment itself' => fn (): array => [['ecs-svc/primary' => CarbonImmutable::now()], [], 'ecs-svc/primary', false],
    'a newer deployment, read before it became primary' => fn (): array => [['ecs-svc/primary' => CarbonImmutable::now()->subHour(), 'ecs-svc/task' => CarbonImmutable::now()], [], 'ecs-svc/task', false],
    'a newer deployment superseded by another before a rollback to an older one' => fn (): array => [['ecs-svc/primary' => CarbonImmutable::now()->subDay(), 'ecs-svc/task' => CarbonImmutable::now()->subHour(), 'ecs-svc/later' => CarbonImmutable::now()], ['ecs-svc/later'], 'ecs-svc/task', true],
    'a deployment not listed' => fn (): array => [['ecs-svc/primary' => CarbonImmutable::now()], [], 'ecs-svc/task', false],
    'a primary deployment without a creation time' => fn (): array => [['ecs-svc/task' => CarbonImmutable::now()->subHour()], [], 'ecs-svc/task', false],
]);

it('counts the replacements as running once every task of the primary deployment is', function (int $serviceDesiredCount, int $desiredCount, int $runningCount, array $failedDeploymentIds, bool $areRunning): void {
    expect((new EcsServiceState(
        primaryDeploymentId: 'ecs-svc/primary',
        deploymentCount: 2,
        desiredCount: $serviceDesiredCount,
        runningCount: 2,
        pendingCount: 0,
        maximumPercent: 200,
        primaryDesiredCount: $desiredCount,
        primaryRunningCount: $runningCount,
        deploymentsCreatedAt: [],
        failedDeploymentIds: array_values($failedDeploymentIds),
    ))->areReplacementsRunning())->toBe($areRunning);
})->with([
    'none running yet' => [2, 2, 0, [], false],
    'some running' => [2, 2, 1, [], false],
    'all running' => [2, 2, 2, [], true],
    'a new deployment reporting no tasks yet while the service wants some' => [2, 0, 0, [], false],
    'a service scaled to none' => [0, 0, 0, [], true],
    'all running in a primary deployment the circuit breaker failed' => [2, 2, 2, ['ecs-svc/primary'], false],
]);

it('lets a replaced deployment drain once the replacements are running, or when it is the oldest and ECS has no room to start them', function (EcsServiceState $state, string $deploymentId, bool $canDrain): void {
    expect($state->canDrain($deploymentId))->toBe($canDrain);
})->with([
    'the replacements running' => fn (): array => [$rollout(runningCount: 4, primaryRunningCount: 2), 'ecs-svc/older', true],
    'the replacements starting, with room for them' => fn (): array => [$rollout(runningCount: 2, pendingCount: 2), 'ecs-svc/older', false],
    'no room for the replacements, the oldest deployment' => fn (): array => [$rollout(runningCount: 4), 'ecs-svc/oldest', true],
    'no room for the replacements, a newer deployment' => fn (): array => [$rollout(runningCount: 4), 'ecs-svc/older', false],
    'no room, while ECS is still starting the tasks of a newer deployment' => fn (): array => [$rollout(runningCount: 2, pendingCount: 2), 'ecs-svc/oldest', false],
    'room for the replacements, which ECS has not started yet' => fn (): array => [$rollout(runningCount: 3), 'ecs-svc/oldest', false],
    'no room, with a primary deployment ECS has not given any tasks' => fn (): array => [new EcsServiceState(
        primaryDeploymentId: 'ecs-svc/primary',
        deploymentCount: 3,
        desiredCount: 2,
        runningCount: 4,
        pendingCount: 0,
        maximumPercent: 200,
        primaryDesiredCount: 0,
        primaryRunningCount: 0,
        deploymentsCreatedAt: [
            'ecs-svc/oldest' => CarbonImmutable::now()->subDay(),
            'ecs-svc/older' => CarbonImmutable::now()->subHour(),
            'ecs-svc/primary' => CarbonImmutable::now(),
        ],
        failedDeploymentIds: [],
    ), 'ecs-svc/oldest', true],
    'no room, with an unknown task limit' => fn (): array => [$rollout(runningCount: 4, maximumPercent: null), 'ecs-svc/oldest', false],
    'no room, for a primary deployment the circuit breaker failed' => fn (): array => [$rollout(runningCount: 4, failedDeploymentIds: ['ecs-svc/primary']), 'ecs-svc/oldest', false],
    'the primary deployment itself' => fn (): array => [$rollout(runningCount: 4), 'ecs-svc/primary', false],
]);

it('lets the rollback to an older deployment go on after a deployment it rolled back from had superseded another', function (): void {
    // `ecs-svc/rollback` completed; `ecs-svc/superseded` took over, then `ecs-svc/failed` took over from it before it
    // completed, failed, and rolled back to `ecs-svc/rollback`. The other two deployments' tasks fill the task limit.
    $state = new EcsServiceState(
        primaryDeploymentId: 'ecs-svc/rollback',
        deploymentCount: 3,
        desiredCount: 2,
        runningCount: 4,
        pendingCount: 0,
        maximumPercent: 200,
        primaryDesiredCount: 2,
        primaryRunningCount: 0,
        deploymentsCreatedAt: [
            'ecs-svc/rollback' => CarbonImmutable::now()->subDay(),
            'ecs-svc/superseded' => CarbonImmutable::now()->subHour(),
            'ecs-svc/failed' => CarbonImmutable::now(),
        ],
        failedDeploymentIds: ['ecs-svc/failed'],
    );

    expect($state->canDrain('ecs-svc/superseded'))->toBeTrue()
        ->and($state->canDrain('ecs-svc/failed'))->toBeFalse();
});

it('counts a deployment as replaced once a newer one was seen, even after ECS stops listing it', function (): void {
    // `ecs-svc/failed` superseded `ecs-svc/superseded`, failed, rolled back to `ecs-svc/rollback`, and is no longer
    // listed. Read on its own, this looks like `ecs-svc/superseded` is the newest deployment.
    $state = new EcsServiceState(
        primaryDeploymentId: 'ecs-svc/rollback',
        deploymentCount: 2,
        desiredCount: 2,
        runningCount: 4,
        pendingCount: 0,
        maximumPercent: 200,
        primaryDesiredCount: 2,
        primaryRunningCount: 2,
        deploymentsCreatedAt: [
            'ecs-svc/rollback' => CarbonImmutable::now()->subDay(),
            'ecs-svc/superseded' => CarbonImmutable::now()->subHour(),
        ],
        failedDeploymentIds: [],
    );

    expect($state->canDrain('ecs-svc/superseded'))->toBeFalse()
        ->and($state->canDrain('ecs-svc/superseded', isKnownSuperseded: true))->toBeTrue()
        ->and($state->canDrain('ecs-svc/rollback', isKnownSuperseded: true))->toBeFalse()
        ->and($state->canDrain('ecs-svc/unlisted', isKnownSuperseded: true))->toBeFalse();
});
