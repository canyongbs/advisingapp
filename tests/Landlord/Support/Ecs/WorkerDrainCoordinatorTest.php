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

use App\Enums\WorkerDrainReason;
use App\Exceptions\EcsTaskProtectionException;
use App\Exceptions\WorkerDrainOverdueException;
use App\Support\Ecs\EcsServiceState;
use App\Support\Ecs\EcsTaskIdentity;
use App\Support\Ecs\EcsTaskProtector;
use App\Support\Ecs\EcsWorkerServiceClient;
use App\Support\Ecs\ScaleInDrainClaims;
use App\Support\Ecs\WorkerDrainCoordinator;
use App\Support\Ecs\WorkerDrainState;
use App\Support\QueueAutoscale\QueueAutoscaleService;
use Aws\Command;
use Aws\Exception\AwsException;
use Carbon\CarbonImmutable;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Process\InvokedProcess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Mockery\MockInterface;

use function Pest\Laravel\travel;

// Per process, so parallel test workers do not share drain state.
$directory = sys_get_temp_dir() . '/worker-drain-coordinator-' . getmypid();

$task = new EcsTaskIdentity('task-a', 'cluster-arn', 'worker-service', 'ecs-svc/current');

beforeEach(function () use ($directory): void {
    config(['queue-autoscale.manager.log_channel' => 'null']);
    Event::fake([MessageLogged::class]);

    File::deleteDirectory($directory);
    File::ensureDirectoryExists($directory);
});

afterEach(function () use ($directory): void {
    File::deleteDirectory($directory);
});

/**
 * @return array{WorkerDrainCoordinator, WorkerDrainState, EcsWorkerServiceClient&MockInterface, QueueAutoscaleService&MockInterface, EcsTaskProtector&MockInterface, ScaleInDrainClaims&MockInterface}
 */
$drainFixture = function () use ($directory, $task): array {
    $ecs = Mockery::mock(EcsWorkerServiceClient::class);
    $ecs->allows('identifyCurrentTask')->andReturn($task)->byDefault();
    $ecs->allows('stoppableTaskArns')->andReturn([])->byDefault();

    $queueAutoscale = Mockery::mock(QueueAutoscaleService::class);

    $protector = Mockery::mock(EcsTaskProtector::class);
    $protector->allows('protectedUntil')->andReturnNull()->byDefault();

    $claims = Mockery::mock(ScaleInDrainClaims::class);
    $state = new WorkerDrainState($directory);

    assert($ecs instanceof EcsWorkerServiceClient);
    assert($queueAutoscale instanceof QueueAutoscaleService);
    assert($protector instanceof EcsTaskProtector);
    assert($claims instanceof ScaleInDrainClaims);

    $coordinator = new WorkerDrainCoordinator($ecs, $state, $queueAutoscale, $protector, $claims);

    // Past the watcher's startup wait, which only the tests about it need.
    travel(WorkerDrainCoordinator::STARTUP_SECONDS + 1)->seconds();

    return [$coordinator, $state, $ecs, $queueAutoscale, $protector, $claims];
};

/**
 * The current deployment started this task an hour ago; `ecs-svc/newer` and `ecs-svc/later` came after it.
 */
$serviceState = fn (string $primaryDeploymentId = 'ecs-svc/current', int $deploymentCount = 1, int $desiredCount = 2, int $runningCount = 2, int $primaryDesiredCount = 2, int $primaryRunningCount = 2): EcsServiceState => new EcsServiceState(
    primaryDeploymentId: $primaryDeploymentId,
    deploymentCount: $deploymentCount,
    desiredCount: $desiredCount,
    runningCount: $runningCount,
    pendingCount: 0,
    maximumPercent: 200,
    primaryDesiredCount: $primaryDesiredCount,
    primaryRunningCount: $primaryRunningCount,
    deploymentsCreatedAt: [
        'ecs-svc/current' => CarbonImmutable::now()->subHour(),
        'ecs-svc/newer' => CarbonImmutable::now()->subMinutes(5),
        'ecs-svc/later' => CarbonImmutable::now()->subMinute(),
    ],
    failedDeploymentIds: [],
);

$wasLogged = fn (string $message): bool => Event::dispatched(MessageLogged::class)
    ->contains(fn (array $arguments): bool => $arguments[0]->message === $message);

/**
 * Starts a separate process that holds the drain lock, as the drain watcher or `ecs:worker-drain` would, and returns
 * once it holds it. The process runs the `$whileLocked` PHP code and then releases the lock. With `$afterMarker`, it
 * waits for that file before running the code, so the code lands only once the test has reached that point.
 */
$holdDrainLock = function (string $whileLocked, ?string $afterMarker = null) use ($directory): InvokedProcess {
    $lockedMarker = "{$directory}/locked";

    $wait = ($afterMarker === null)
        ? 'usleep(500000);'
        : sprintf('$deadline = microtime(true) + 5; while ((! is_file(%s)) && (microtime(true) < $deadline)) { usleep(10000); } usleep(200000);', var_export($afterMarker, true));

    $process = Process::start([PHP_BINARY, '-r', sprintf(
        '$lock = fopen(%s, "c"); flock($lock, LOCK_EX); touch(%s); %s %s flock($lock, LOCK_UN);',
        var_export($directory . '/' . WorkerDrainState::LOCK_FILENAME, true),
        var_export($lockedMarker, true),
        $wait,
        $whileLocked,
    )]);

    $deadline = microtime(true) + 5;

    while ((! is_file($lockedMarker)) && (microtime(true) < $deadline)) {
        Sleep::usleep(10000);
    }

    expect(is_file($lockedMarker))->toBeTrue();

    return $process;
};

/**
 * PHP code that writes the drain file as another process would.
 *
 * @param array<string, mixed> $drain
 */
$writeDrainFile = fn (array $drain): string => sprintf(
    'file_put_contents(%s, %s);',
    var_export($directory . '/' . WorkerDrainState::FILENAME, true),
    var_export(json_encode($drain), true),
);

describe('deployment', function () use ($drainFixture, $serviceState, $wasLogged, $task): void {
    it('drains the task once a newer deployment has replaced its own on two checks in a row and its tasks are running', function () use ($drainFixture, $serviceState, $wasLogged): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        $ecs->allows('describeService')->andReturn($serviceState(primaryDeploymentId: 'ecs-svc/newer', deploymentCount: 2));
        $queueAutoscale->expects('stop')->once();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        $coordinator->check();

        expect($state->isDraining())->toBeFalse();

        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::Deployment)
            ->and($wasLogged('Worker task draining: taking no new jobs and finishing the ones it has'))->toBeTrue();
    });

    it('keeps taking jobs until every task of the new deployment is running', function () use ($drainFixture, $serviceState): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        $ecs->expects('describeService')->times(3)->andReturn($serviceState(primaryDeploymentId: 'ecs-svc/newer', deploymentCount: 2, primaryRunningCount: 1));
        $ecs->expects('describeService')->twice()->andReturn($serviceState(primaryDeploymentId: 'ecs-svc/newer', deploymentCount: 2));
        $queueAutoscale->expects('stop')->once();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        // As while the new tasks are still starting, or when they keep failing to start.
        $coordinator->check();
        $coordinator->check();
        $coordinator->check();

        expect($state->isDraining())->toBeFalse();

        $coordinator->check();
        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::Deployment);
    });

    it('does not drain for an ECS read that has not caught up with the deployment that started the task', function (array $deploymentsCreatedAt) use ($drainFixture): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        $ecs->allows('describeService')->andReturn(new EcsServiceState('ecs-svc/older', 1, 2, 2, 0, 200, 2, 2, $deploymentsCreatedAt, []));
        $queueAutoscale->expects('stop')->never();

        $coordinator->check();
        $coordinator->check();
        $coordinator->check();

        expect($state->isDraining())->toBeFalse();
    })->with([
        'the task\'s deployment not listed yet' => fn (): array => ['ecs-svc/older' => CarbonImmutable::now()->subDay()],
        'the task\'s deployment listed as the newer one' => fn (): array => [
            'ecs-svc/older' => CarbonImmutable::now()->subDay(),
            'ecs-svc/current' => CarbonImmutable::now()->subHour(),
        ],
    ]);

    it('starts confirming again when another deployment takes over', function () use ($drainFixture, $serviceState): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        $ecs->expects('describeService')->once()->andReturn($serviceState(primaryDeploymentId: 'ecs-svc/newer', deploymentCount: 2));
        $ecs->expects('describeService')->twice()->andReturn($serviceState(primaryDeploymentId: 'ecs-svc/later', deploymentCount: 3));
        $queueAutoscale->expects('stop')->once();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        $coordinator->check();
        $coordinator->check();

        expect($state->isDraining())->toBeFalse();

        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::Deployment);
    });

    it('drains a task of a failed deployment once the circuit breaker has rolled back to an older one', function () use ($drainFixture): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        // This task's deployment, `ecs-svc/current`, failed; the rollback made an older deployment primary again.
        $ecs->allows('describeService')->andReturn(new EcsServiceState(
            primaryDeploymentId: 'ecs-svc/previous',
            deploymentCount: 2,
            desiredCount: 2,
            runningCount: 3,
            pendingCount: 0,
            maximumPercent: 200,
            primaryDesiredCount: 2,
            primaryRunningCount: 2,
            deploymentsCreatedAt: [
                'ecs-svc/previous' => CarbonImmutable::now()->subDay(),
                'ecs-svc/current' => CarbonImmutable::now()->subHour(),
            ],
            failedDeploymentIds: ['ecs-svc/current'],
        ));
        $queueAutoscale->expects('stop')->once();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        $coordinator->check();
        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::Deployment);
    });

    it('needs two checks in a row again after a check fails', function () use ($drainFixture, $serviceState): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        $ecs->expects('describeService')->once()->andReturn($serviceState(primaryDeploymentId: 'ecs-svc/newer', deploymentCount: 2));
        $ecs->expects('describeService')->once()->andThrow(new AwsException('Throttling', new Command('DescribeServices')));
        $ecs->expects('describeService')->twice()->andReturn($serviceState(primaryDeploymentId: 'ecs-svc/newer', deploymentCount: 2));
        $queueAutoscale->expects('stop')->once();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        $coordinator->check();
        $coordinator->check();
        $coordinator->check();

        expect($state->isDraining())->toBeFalse();

        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::Deployment);
    });

    it('does not drain a task started by the primary deployment', function () use ($drainFixture, $serviceState, $task): void {
        [$coordinator, $state, $ecs, $queueAutoscale, , $claims] = $drainFixture();
        $ecs->allows('describeService')->andReturn($serviceState());
        $ecs->expects('runningTaskArns')->never();
        $claims->expects('reconcile')->with($task, null, null, 0, false)->andReturnFalse();
        $queueAutoscale->expects('stop')->never();

        $coordinator->check();

        expect($state->isDraining())->toBeFalse();
    });

    it('lets the tasks of the oldest deployment drain when protected tasks leave ECS no room to start the new ones', function () use ($drainFixture, $serviceState): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        // As when `ecs-svc/later` took over before the tasks of `ecs-svc/current` drained for `ecs-svc/newer`: both
        // deployments' tasks are running, so ECS cannot start any for `ecs-svc/later`.
        $ecs->allows('describeService')->andReturn($serviceState(primaryDeploymentId: 'ecs-svc/later', deploymentCount: 3, runningCount: 4, primaryRunningCount: 0));
        $queueAutoscale->expects('stop')->once();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        $coordinator->check();
        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::Deployment);
    });

    it('keeps a deployment drain while the task\'s deployment is still replaced', function () use ($drainFixture, $serviceState): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        $state->start(WorkerDrainReason::Deployment);
        $ecs->allows('describeService')->andReturn($serviceState(primaryDeploymentId: 'ecs-svc/newer', deploymentCount: 2));
        $queueAutoscale->expects('start')->never();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        $coordinator->check();
        $coordinator->check();
        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::Deployment);
    });

    it('takes jobs again once a rollback makes the task\'s deployment primary again on two checks in a row', function () use ($drainFixture, $serviceState, $wasLogged): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        $state->start(WorkerDrainReason::Deployment);
        $ecs->allows('describeService')->andReturn($serviceState(deploymentCount: 2));
        $queueAutoscale->expects('start')->once();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::Deployment);

        $coordinator->check();

        expect($state->isDraining())->toBeFalse()
            ->and($wasLogged('Worker task deployment drain undone after a rollback; taking jobs again'))->toBeTrue();
    });

    it('needs two checks in a row again to undo a deployment drain after a check fails', function () use ($drainFixture, $serviceState): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        $state->start(WorkerDrainReason::Deployment);
        $ecs->expects('describeService')->once()->andReturn($serviceState(deploymentCount: 2));
        $ecs->expects('describeService')->once()->andThrow(new AwsException('Throttling', new Command('DescribeServices')));
        $ecs->expects('describeService')->twice()->andReturn($serviceState(deploymentCount: 2));
        $queueAutoscale->expects('start')->once();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        $coordinator->check();
        $coordinator->check();
        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::Deployment);

        $coordinator->check();

        expect($state->isDraining())->toBeFalse();
    });

    it('does not start releasing protection while a rollback is being confirmed', function () use ($drainFixture, $serviceState): void {
        [$coordinator, $state, $ecs, $queueAutoscale, $protector] = $drainFixture();
        $state->start(WorkerDrainReason::Deployment);
        $ecs->allows('describeService')->andReturn($serviceState(deploymentCount: 2));
        // Every worker has finished, so the drain is ready to release protection.
        $queueAutoscale->allows('isRunning')->andReturnFalse();
        $queueAutoscale->allows('workerProcessIds')->andReturn([]);
        $queueAutoscale->expects('start')->once();
        $protector->expects('release')->never();

        $coordinator->check();
        $coordinator->check();

        expect($state->isDraining())->toBeFalse();
    });

    it('fails the healthcheck of a drained task once a rollback makes its deployment primary again on two checks in a row', function (bool $isReleaseRecorded) use ($drainFixture, $serviceState, $wasLogged): void {
        Exceptions::fake();

        [$coordinator, $state, $ecs, $queueAutoscale, $protector] = $drainFixture();
        $state->start(WorkerDrainReason::Deployment);
        $isReleaseRecorded ? $state->markProtectionReleased() : $state->markProtectionReleaseStarted();
        $ecs->allows('describeService')->andReturn($serviceState(deploymentCount: 2));
        $queueAutoscale->expects('start')->never();
        $queueAutoscale->allows('isRunning')->andReturnFalse();
        $queueAutoscale->allows('workerProcessIds')->andReturn([]);
        // An unrecorded release is retried, and recorded once it succeeds.
        $protector->allows('release');

        $coordinator->check();

        expect($state->isAwaitingReplacement())->toBeFalse();

        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::Deployment)
            ->and($state->isAwaitingReplacement())->toBeTrue()
            ->and($state->isOverdue())->toBeTrue()
            ->and($wasLogged('Drained worker task\'s deployment is primary again after a rollback; failing its healthcheck so ECS replaces it'))->toBeTrue();

        $coordinator->check();

        // The healthcheck limit was passed on purpose, so the drain is not reported as stuck.
        Exceptions::assertNothingReported();
    })->with([
        'a release that was recorded' => true,
        'a release that was not recorded' => false,
    ]);

    it('does not replace a drained task while its deployment is still replaced', function () use ($drainFixture, $serviceState): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        $state->start(WorkerDrainReason::Deployment);
        $state->markProtectionReleased();
        $ecs->allows('describeService')->andReturn($serviceState(primaryDeploymentId: 'ecs-svc/newer', deploymentCount: 2));
        $queueAutoscale->expects('start')->never();

        $coordinator->check();
        $coordinator->check();

        expect($state->isAwaitingReplacement())->toBeFalse();
    });

    it('leaves a deployment drain as it is while the task cannot be identified', function () use ($drainFixture): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        $state->start(WorkerDrainReason::Deployment);
        $ecs->allows('identifyCurrentTask')->andReturnNull();
        $ecs->expects('describeService')->never();
        $queueAutoscale->expects('isRunning')->never();

        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::Deployment);
    });

    it('drains a deployment superseded before a rollback to an older one, so the rollback is not blocked', function () use ($drainFixture): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        // `ecs-svc/later` took over from this task's deployment before it completed, failed, and rolled back to
        // `ecs-svc/previous`, which has no tasks left and no room to start any.
        $ecs->allows('describeService')->andReturn(new EcsServiceState(
            primaryDeploymentId: 'ecs-svc/previous',
            deploymentCount: 3,
            desiredCount: 2,
            runningCount: 4,
            pendingCount: 0,
            maximumPercent: 200,
            primaryDesiredCount: 2,
            primaryRunningCount: 0,
            deploymentsCreatedAt: [
                'ecs-svc/previous' => CarbonImmutable::now()->subDay(),
                'ecs-svc/current' => CarbonImmutable::now()->subHour(),
                'ecs-svc/later' => CarbonImmutable::now()->subMinute(),
            ],
            failedDeploymentIds: ['ecs-svc/later'],
        ));
        $queueAutoscale->expects('stop')->once();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        $coordinator->check();
        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::Deployment);
    });

    it('leaves a deployment drain as it is while ECS cannot be read', function () use ($drainFixture): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        $state->start(WorkerDrainReason::Deployment);
        $ecs->allows('describeService')->andThrow(new AwsException('Throttling', new Command('DescribeServices')));
        $queueAutoscale->expects('isRunning')->never();
        $queueAutoscale->expects('start')->never();

        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::Deployment);
    });

    it('still drains a superseded deployment once ECS stops listing the failed deployment that superseded it', function () use ($drainFixture): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        // `ecs-svc/later` superseded this task's deployment, then failed, was rolled back to `ecs-svc/previous`, and is
        // no longer listed.
        $ecs->expects('describeService')->once()->andReturn(new EcsServiceState(
            primaryDeploymentId: 'ecs-svc/later',
            deploymentCount: 3,
            desiredCount: 2,
            runningCount: 4,
            pendingCount: 0,
            maximumPercent: 200,
            primaryDesiredCount: 2,
            primaryRunningCount: 0,
            deploymentsCreatedAt: [
                'ecs-svc/previous' => CarbonImmutable::now()->subDay(),
                'ecs-svc/current' => CarbonImmutable::now()->subHour(),
                'ecs-svc/later' => CarbonImmutable::now()->subMinute(),
            ],
            failedDeploymentIds: [],
        ));
        $ecs->expects('describeService')->twice()->andReturn(new EcsServiceState(
            primaryDeploymentId: 'ecs-svc/previous',
            deploymentCount: 2,
            desiredCount: 2,
            runningCount: 4,
            pendingCount: 0,
            maximumPercent: 200,
            primaryDesiredCount: 2,
            primaryRunningCount: 2,
            deploymentsCreatedAt: [
                'ecs-svc/previous' => CarbonImmutable::now()->subDay(),
                'ecs-svc/current' => CarbonImmutable::now()->subHour(),
            ],
            failedDeploymentIds: [],
        ));
        $queueAutoscale->expects('stop')->once();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        $coordinator->check();
        $coordinator->check();
        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::Deployment);
    });

    it('does not drain until the watcher has been running long enough for ECS reads to have caught up', function () use ($drainFixture, $serviceState): void {
        [, $state, $ecs, $queueAutoscale, $protector, $claims] = $drainFixture();
        $ecs->allows('describeService')->andReturn($serviceState(primaryDeploymentId: 'ecs-svc/newer', deploymentCount: 2));
        $queueAutoscale->expects('stop')->once();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        // As for a task a rollback has just started, whose first reads may still be from before the rollback.
        $coordinator = new WorkerDrainCoordinator($ecs, $state, $queueAutoscale, $protector, $claims);

        $coordinator->check();
        $coordinator->check();

        expect($state->isDraining())->toBeFalse();

        travel(WorkerDrainCoordinator::STARTUP_SECONDS)->seconds();

        $coordinator->check();

        expect($state->isDraining())->toBeFalse();

        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::Deployment);
    });

    it('needs two fresh checks in a row after a manual drain is cancelled', function () use ($drainFixture, $serviceState): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        $ecs->allows('describeService')->andReturn($serviceState(primaryDeploymentId: 'ecs-svc/newer', deploymentCount: 2));
        $queueAutoscale->expects('stop')->twice();
        $queueAutoscale->expects('start')->once();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        $coordinator->check();

        expect($coordinator->drainManually())->toBeTrue();

        $coordinator->check();

        expect($coordinator->resume())->toBeTrue();

        $coordinator->check();

        expect($state->isDraining())->toBeFalse();

        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::Deployment);
    });

    it('refuses to cancel a deployment drain by hand', function () use ($drainFixture): void {
        [$coordinator, $state, , $queueAutoscale] = $drainFixture();
        $state->start(WorkerDrainReason::Deployment);
        $queueAutoscale->expects('start')->never();

        expect($coordinator->resume())->toBeFalse()
            ->and($state->reason())->toBe(WorkerDrainReason::Deployment);
    });
});

describe('scale-in', function () use ($drainFixture, $serviceState, $wasLogged, $task, $directory): void {
    it('only counts excess tasks that are still there 30 seconds later', function () use ($drainFixture, $serviceState, $task): void {
        [$coordinator, , $ecs, , , $claims] = $drainFixture();
        $ecs->allows('describeService')->andReturn($serviceState(desiredCount: 1));
        $ecs->allows('runningTaskArns')->andReturn(['task-a', 'task-b']);

        $claims->expects('reconcile')->twice()->with($task, null, ['task-a', 'task-b'], 0, false)->andReturnFalse()->ordered();
        $claims->expects('reconcile')->with($task, null, ['task-a', 'task-b'], 1, false)->andReturnFalse()->ordered();

        $coordinator->check();

        travel(20)->seconds();

        $coordinator->check();

        travel(11)->seconds();

        $coordinator->check();
    });

    it('starts timing excess tasks again once they are gone', function () use ($drainFixture, $serviceState, $task): void {
        [$coordinator, , $ecs, , , $claims] = $drainFixture();
        $ecs->allows('describeService')->andReturn($serviceState(desiredCount: 1), $serviceState(), $serviceState(desiredCount: 1));
        $ecs->allows('runningTaskArns')->andReturn(['task-a', 'task-b']);
        $claims->expects('reconcile')->times(3)->with($task, null, Mockery::any(), 0, false)->andReturnFalse();

        $coordinator->check();

        travel(31)->seconds();

        $coordinator->check();
        $coordinator->check();
    });

    it('starts timing excess tasks again after a failed check', function () use ($drainFixture, $serviceState, $task): void {
        [$coordinator, , $ecs, , , $claims] = $drainFixture();
        $ecs->expects('describeService')->once()->andReturn($serviceState(desiredCount: 1))->ordered();
        $ecs->expects('describeService')->once()->andThrow(new AwsException('Throttling', new Command('DescribeServices')))->ordered();
        $ecs->expects('describeService')->once()->andReturn($serviceState(desiredCount: 1))->ordered();
        $ecs->allows('runningTaskArns')->andReturn(['task-a', 'task-b']);
        $claims->expects('reconcile')->twice()->with($task, null, ['task-a', 'task-b'], 0, false)->andReturnFalse();

        $coordinator->check();
        $coordinator->check();

        travel(31)->seconds();

        $coordinator->check();
    });

    it('starts timing excess tasks again after a manual drain', function () use ($drainFixture, $serviceState, $task): void {
        [$coordinator, $state, $ecs, $queueAutoscale, , $claims] = $drainFixture();
        $ecs->allows('describeService')->andReturn($serviceState(desiredCount: 1));
        $ecs->allows('runningTaskArns')->andReturn(['task-a', 'task-b']);
        $claims->expects('reconcile')->twice()->with($task, null, ['task-a', 'task-b'], 0, false)->andReturnFalse();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        $coordinator->check();

        $state->start(WorkerDrainReason::Manual);

        travel(31)->seconds();

        $coordinator->check();

        $state->clear();

        $coordinator->check();
    });

    it('does not drain for excess tasks ECS can stop itself', function () use ($drainFixture, $serviceState, $task): void {
        [$coordinator, $state, $ecs, $queueAutoscale, , $claims] = $drainFixture();
        $ecs->allows('describeService')->andReturn($serviceState(desiredCount: 1));
        $ecs->allows('runningTaskArns')->andReturn(['task-a', 'task-b']);
        $ecs->expects('stoppableTaskArns')->twice()->with($task, ['task-b'])->andReturn(['task-b']);
        $claims->expects('reconcile')->twice()->with($task, null, ['task-a'], 0, false)->andReturnFalse();
        $queueAutoscale->expects('stop')->never();

        $coordinator->check();

        travel(31)->seconds();

        $coordinator->check();

        expect($state->isDraining())->toBeFalse();
    });

    it('drains the task when it is chosen to leave', function () use ($drainFixture, $serviceState): void {
        [$coordinator, $state, $ecs, $queueAutoscale, , $claims] = $drainFixture();
        $ecs->allows('describeService')->andReturn($serviceState(desiredCount: 1));
        $ecs->allows('runningTaskArns')->andReturn(['task-a', 'task-b']);
        $claims->allows('reconcile')->andReturnTrue();
        $queueAutoscale->expects('stop')->once();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::ScaleIn);
    });

    it('takes jobs again when scale-in no longer needs the task', function () use ($drainFixture, $serviceState, $wasLogged, $task): void {
        [$coordinator, $state, $ecs, $queueAutoscale, , $claims] = $drainFixture();
        $state->start(WorkerDrainReason::ScaleIn);
        $ecs->allows('describeService')->andReturn($serviceState());
        $ecs->allows('runningTaskArns')->andReturn(['task-a', 'task-b']);
        $claims->expects('reconcile')->with($task, null, ['task-a', 'task-b'], 0, true)->andReturnFalse();
        $queueAutoscale->expects('start')->once();

        $coordinator->check();

        expect($state->isDraining())->toBeFalse()
            ->and($wasLogged('Worker task drain cancelled; taking jobs again'))->toBeTrue();
    });

    it('leaves the drain alone once ECS is stopping the task', function () use ($drainFixture, $serviceState): void {
        [$coordinator, $state, $ecs, $queueAutoscale, , $claims] = $drainFixture();
        $state->start(WorkerDrainReason::ScaleIn);
        $ecs->allows('describeService')->andReturn($serviceState(desiredCount: 1));
        $ecs->allows('runningTaskArns')->andReturn(['task-b']);
        $claims->expects('reconcile')->never();
        $queueAutoscale->expects('start')->never();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::ScaleIn);
    });

    it('keeps its claim after releasing protection until ECS stops the task', function () use ($drainFixture, $serviceState, $task): void {
        [$coordinator, $state, $ecs, $queueAutoscale, , $claims] = $drainFixture();
        $state->start(WorkerDrainReason::ScaleIn);
        $state->markProtectionReleased();
        $ecs->allows('describeService')->andReturn($serviceState(desiredCount: 1));
        $ecs->allows('runningTaskArns')->andReturn(['task-a', 'task-b']);
        $claims->expects('reconcile')->with($task, null, ['task-a', 'task-b'], 1, true)->andReturnTrue();
        $queueAutoscale->expects('start')->never();

        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::ScaleIn)
            ->and($state->isProtectionReleased())->toBeTrue()
            ->and($state->isAwaitingReplacement())->toBeFalse();
    });

    it('has ECS replace the task instead of taking jobs again when it is no longer needed after releasing protection', function () use ($drainFixture, $serviceState, $wasLogged): void {
        Exceptions::fake();

        [$coordinator, $state, $ecs, $queueAutoscale, , $claims] = $drainFixture();
        $state->start(WorkerDrainReason::ScaleIn);
        $state->markProtectionReleased();
        $ecs->expects('describeService')->once()->andReturn($serviceState());
        $ecs->allows('runningTaskArns')->andReturn(['task-a', 'task-b']);
        $claims->expects('reconcile')->once()->andReturnFalse();
        $queueAutoscale->expects('start')->never();

        $coordinator->check();
        $coordinator->check();

        expect($state->isAwaitingReplacement())->toBeTrue()
            ->and($state->isOverdue())->toBeTrue()
            ->and($wasLogged('Drained worker task is no longer needed; failing its healthcheck so ECS replaces it'))->toBeTrue();

        Exceptions::assertNothingReported();
    });

    it('has ECS replace the task when it is no longer needed after asking ECS to release protection, even though the release was never recorded', function () use ($drainFixture, $serviceState): void {
        [$coordinator, $state, $ecs, $queueAutoscale, $protector, $claims] = $drainFixture();
        $state->start(WorkerDrainReason::ScaleIn);
        $state->markProtectionReleaseStarted();
        $ecs->allows('describeService')->andReturn($serviceState());
        $ecs->allows('runningTaskArns')->andReturn(['task-a', 'task-b']);
        $claims->allows('reconcile')->andReturnFalse();
        $queueAutoscale->expects('start')->never();
        $queueAutoscale->allows('isRunning')->andReturnFalse();
        $queueAutoscale->allows('workerProcessIds')->andReturn([]);
        $protector->allows('release');

        $coordinator->check();

        expect($state->isDraining())->toBeTrue()
            ->and($state->isAwaitingReplacement())->toBeTrue()
            ->and($state->isOverdue())->toBeTrue();
    });

    it('leaves a task that released protection for a deployment to stop', function () use ($drainFixture, $serviceState): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        $state->start(WorkerDrainReason::ScaleIn);
        $state->markProtectionReleased();
        $ecs->allows('describeService')->andReturn($serviceState(primaryDeploymentId: 'ecs-svc/newer', deploymentCount: 2));
        $queueAutoscale->expects('stop')->never();

        $coordinator->check();
        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::ScaleIn)
            ->and($state->isProtectionReleased())->toBeTrue();
    });

    it('turns a scale-in drain into a deployment drain when its deployment is replaced, keeping its start time', function () use ($drainFixture, $serviceState, $directory): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        $state->start(WorkerDrainReason::ScaleIn);

        $startedAt = now()->subMinutes(10)->getTimestamp();
        touch($directory . '/' . WorkerDrainState::FILENAME, $startedAt);

        $ecs->allows('describeService')->andReturn($serviceState(primaryDeploymentId: 'ecs-svc/newer', deploymentCount: 2));
        $queueAutoscale->expects('stop')->once();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::ScaleIn);

        $coordinator->check();

        expect($state->reason())->toBe(WorkerDrainReason::Deployment)
            ->and($state->startedAt()?->getTimestamp())->toBe($startedAt);
    });

    it('keeps the scale-in drain when the queue autoscaler cannot be stopped again for a deployment drain', function () use ($drainFixture, $serviceState, $directory): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        $state->start(WorkerDrainReason::ScaleIn);

        $startedAt = now()->subMinutes(10)->getTimestamp();
        touch($directory . '/' . WorkerDrainState::FILENAME, $startedAt);

        $ecs->allows('describeService')->andReturn($serviceState(primaryDeploymentId: 'ecs-svc/newer', deploymentCount: 2));
        $queueAutoscale->expects('stop')->andThrow(new RuntimeException('s6-svc failed'));
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        $coordinator->check();
        $coordinator->check();

        // Its workers may still be finishing jobs, so the drain file must stay to keep the healthcheck passing.
        expect($state->reason())->toBe(WorkerDrainReason::ScaleIn)
            ->and($state->startedAt()?->getTimestamp())->toBe($startedAt);
    });

    it('does not consider scale-in while a deployment is in progress', function () use ($drainFixture, $serviceState): void {
        [$coordinator, $state, $ecs, , , $claims] = $drainFixture();
        $ecs->allows('describeService')->andReturn($serviceState(deploymentCount: 2, desiredCount: 1));
        $ecs->expects('runningTaskArns')->never();
        $claims->expects('reconcile')->never();

        $coordinator->check();

        expect($state->isDraining())->toBeFalse();
    });

    it('keeps a drain scale-in still needs when another draining task releases its protection', function () use ($drainFixture, $serviceState): void {
        config(['cache.stores.landlord' => ['driver' => 'array']]);
        Cache::purge('landlord');

        $claims = new ScaleInDrainClaims();
        $taskB = new EcsTaskIdentity('task-b', 'cluster-arn', 'worker-service', 'ecs-svc/current');
        $taskC = new EcsTaskIdentity('task-c', 'cluster-arn', 'worker-service', 'ecs-svc/current');
        $running = ['task-a', 'task-b', 'task-c'];

        // Scale-in to one task: task-b and task-c are the least busy, so they claim both drains.
        $claims->reconcile(new EcsTaskIdentity('task-a', 'cluster-arn', 'worker-service', 'ecs-svc/current'), CarbonImmutable::now()->addMinutes(20), $running, 0, false);

        expect($claims->reconcile($taskB, CarbonImmutable::now()->addMinutes(5), $running, 2, false))->toBeTrue()
            ->and($claims->reconcile($taskC, CarbonImmutable::now()->addMinutes(12), $running, 2, false))->toBeTrue();

        // task-b finishes draining and releases its protection, so ECS can now stop it itself.
        $claims->reconcile($taskB, null, $running, 2, true);

        [, $state, $ecs, $queueAutoscale, $protector] = $drainFixture();
        $state->start(WorkerDrainReason::ScaleIn);
        $ecs->allows('identifyCurrentTask')->andReturn($taskC);
        $ecs->allows('describeService')->andReturn($serviceState(desiredCount: 1, runningCount: 3));
        $ecs->allows('runningTaskArns')->andReturn($running);
        $ecs->allows('stoppableTaskArns')->andReturn(['task-b']);
        $protector->allows('protectedUntil')->andReturn(CarbonImmutable::now()->addMinutes(12));
        $queueAutoscale->expects('start')->never();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        (new WorkerDrainCoordinator($ecs, $state, $queueAutoscale, $protector, $claims))->check();

        expect($state->reason())->toBe(WorkerDrainReason::ScaleIn);
    });
});

describe('failures', function () use ($drainFixture, $serviceState, $wasLogged): void {
    it('leaves the task as it is when ECS cannot be read', function () use ($drainFixture, $wasLogged): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        $ecs->allows('describeService')->andThrow(new AwsException('AccessDenied', new Command('DescribeServices')));
        $queueAutoscale->expects('stop')->never();

        $coordinator->check();

        expect($state->isDraining())->toBeFalse()
            ->and($wasLogged('Worker drain check failed; leaving the task as it is'))->toBeTrue();
    });

    it('logs a failure that keeps happening once, and when checks work again', function () use ($drainFixture, $serviceState, $wasLogged): void {
        [$coordinator, , $ecs, , , $claims] = $drainFixture();
        $ecs->expects('describeService')->times(3)->andThrow(new AwsException('AccessDenied', new Command('DescribeServices'), ['code' => 'AccessDeniedException']));
        $ecs->expects('describeService')->once()->andReturn($serviceState());
        $claims->allows('reconcile')->andReturnFalse();

        $coordinator->check();
        $coordinator->check();
        $coordinator->check();

        $failureLogs = Event::dispatched(MessageLogged::class)
            ->filter(fn (array $arguments): bool => $arguments[0]->message === 'Worker drain check failed; leaving the task as it is');

        expect($failureLogs)->toHaveCount(1)
            ->and($wasLogged('Worker drain checks are working again'))->toBeFalse();

        $coordinator->check();

        expect($wasLogged('Worker drain checks are working again'))->toBeTrue();
    });

    it('does not record a drain when the queue autoscaler could not be stopped', function () use ($drainFixture, $serviceState): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        $ecs->allows('describeService')->andReturn($serviceState(primaryDeploymentId: 'ecs-svc/newer'));
        $queueAutoscale->expects('stop')->andThrow(new RuntimeException('s6-svc failed'));

        $coordinator->check();
        $coordinator->check();

        expect($state->isDraining())->toBeFalse();
    });

    it('does nothing off ECS', function () use ($drainFixture): void {
        [$coordinator, $state, $ecs] = $drainFixture();
        $ecs->allows('identifyCurrentTask')->andReturnNull();
        $ecs->expects('describeService')->never();

        $coordinator->check();

        expect($state->isDraining())->toBeFalse();
    });
});

describe('releasing protection', function () use ($drainFixture, $directory, $wasLogged): void {
    it('waits while the queue autoscaler is still stopping its workers', function () use ($drainFixture): void {
        [$coordinator, $state, , $queueAutoscale, $protector] = $drainFixture();
        $state->start(WorkerDrainReason::Manual);
        $queueAutoscale->allows('isRunning')->andReturnTrue();
        $protector->expects('release')->never();

        $coordinator->check();

        expect($state->isProtectionReleased())->toBeFalse();
    });

    it('stops workers that outlived their manager instead of releasing protection under them', function () use ($drainFixture): void {
        [$coordinator, $state, , $queueAutoscale, $protector] = $drainFixture();
        $state->start(WorkerDrainReason::Manual);
        $queueAutoscale->allows('isRunning')->andReturnFalse();
        $queueAutoscale->allows('workerProcessIds')->andReturn([123]);
        $queueAutoscale->expects('terminateWorkers')->once();
        $protector->expects('release')->never();

        $coordinator->check();

        expect($state->isProtectionReleased())->toBeFalse();
    });

    it('releases protection once no worker is left, and only once', function () use ($drainFixture, $wasLogged): void {
        [$coordinator, $state, , $queueAutoscale, $protector] = $drainFixture();
        $state->start(WorkerDrainReason::Manual);
        $queueAutoscale->allows('isRunning')->andReturnFalse();
        $queueAutoscale->allows('workerProcessIds')->andReturn([]);
        $protector->expects('release')->once();

        $coordinator->check();
        $coordinator->check();

        expect($state->isProtectionReleased())->toBeTrue()
            ->and($wasLogged('Worker task drained and released its scale-in protection'))->toBeTrue();
    });

    it('tries again when the release fails', function () use ($drainFixture): void {
        [$coordinator, $state, , $queueAutoscale, $protector] = $drainFixture();
        $state->start(WorkerDrainReason::Manual);
        $queueAutoscale->allows('isRunning')->andReturnFalse();
        $queueAutoscale->allows('workerProcessIds')->andReturn([]);
        $protector->expects('release')->once()->andThrow(EcsTaskProtectionException::requestRejected(500));
        $protector->expects('release')->once();

        $coordinator->check();

        expect($state->isProtectionReleased())->toBeFalse();

        $coordinator->check();

        expect($state->isProtectionReleased())->toBeTrue();
    });

    it('reports a release that keeps failing once, without reporting each retry, and logs when it works again', function () use ($directory, $wasLogged): void {
        Exceptions::fake();
        config(['app.ecs_agent_uri' => 'http://169.254.170.2/api/task']);
        Http::fakeSequence()
            ->push([], 500)
            ->push([], 500)
            ->push([], 500)
            ->push([], 200);

        $ecs = Mockery::mock(EcsWorkerServiceClient::class);
        $queueAutoscale = Mockery::mock(QueueAutoscaleService::class);
        $queueAutoscale->allows('isRunning')->andReturnFalse();
        $queueAutoscale->allows('workerProcessIds')->andReturn([]);
        $claims = Mockery::mock(ScaleInDrainClaims::class);

        assert($ecs instanceof EcsWorkerServiceClient);
        assert($queueAutoscale instanceof QueueAutoscaleService);
        assert($claims instanceof ScaleInDrainClaims);

        $state = new WorkerDrainState($directory);
        $state->start(WorkerDrainReason::Manual);

        $coordinator = new WorkerDrainCoordinator($ecs, $state, $queueAutoscale, new EcsTaskProtector($directory), $claims);

        $coordinator->check();
        $coordinator->check();
        $coordinator->check();

        $failureLogs = Event::dispatched(MessageLogged::class)
            ->filter(fn (array $arguments): bool => $arguments[0]->message === 'Worker drain check failed; leaving the task as it is');

        expect($failureLogs)->toHaveCount(1)
            ->and($state->isProtectionReleased())->toBeFalse();

        $coordinator->check();

        expect($state->isProtectionReleased())->toBeTrue()
            ->and($wasLogged('Worker drain checks are working again'))->toBeTrue();

        Http::assertSentCount(4);
        Exceptions::assertNothingReported();
    });

    it('cannot be cancelled once ECS was asked to release protection, and keeps asking while the release cannot be recorded', function () use ($drainFixture, $directory): void {
        [$coordinator, $state, , $queueAutoscale, $protector] = $drainFixture();
        $state->start(WorkerDrainReason::Manual);
        $queueAutoscale->allows('isRunning')->andReturnFalse();
        $queueAutoscale->allows('workerProcessIds')->andReturn([]);
        $queueAutoscale->expects('start')->never();

        // ECS releases protection, then the drain file can no longer be replaced, so the release cannot be recorded.
        $protector->expects('release')->once()->andReturnUsing(function () use ($directory): void {
            chmod($directory, 0555);
        });
        $protector->expects('release')->twice();

        try {
            $coordinator->check();

            expect($state->isProtectionReleaseStarted())->toBeTrue()
                ->and($state->isProtectionReleased())->toBeFalse()
                ->and($coordinator->resume())->toBeFalse();

            // The release-started mark is already there, so the unwritable file does not stop ECS being asked again.
            $coordinator->check();

            expect($state->isProtectionReleased())->toBeFalse();
        } finally {
            chmod($directory, 0755);
        }

        $coordinator->check();

        expect($state->isProtectionReleased())->toBeTrue();
    })->skip(fn (): bool => posix_geteuid() === 0, 'Root can write to a read-only directory.');

    it('does not ask ECS to release protection when it cannot record that it is about to', function () use ($drainFixture, $directory): void {
        [$coordinator, $state, , $queueAutoscale, $protector] = $drainFixture();
        $state->start(WorkerDrainReason::Manual);
        $queueAutoscale->allows('isRunning')->andReturnFalse();
        $queueAutoscale->allows('workerProcessIds')->andReturn([]);
        $protector->expects('release')->never();

        // The drain lock file must already exist, as it does once any drain has started.
        touch($directory . '/' . WorkerDrainState::LOCK_FILENAME);
        chmod($directory, 0555);

        try {
            $coordinator->check();
        } finally {
            chmod($directory, 0755);
        }

        expect($state->isProtectionReleaseStarted())->toBeFalse();
    })->skip(fn (): bool => posix_geteuid() === 0, 'Root can write to a read-only directory.');

    it('logs a failure to finish the drain once instead of crashing, and still reports the drain overdue', function () use ($drainFixture, $directory): void {
        Exceptions::fake();

        [$coordinator, $state, , $queueAutoscale] = $drainFixture();
        $state->start(WorkerDrainReason::Manual);
        $queueAutoscale->allows('isRunning')->andThrow(new RuntimeException('s6-svstat failed'));
        touch($directory . '/' . WorkerDrainState::FILENAME, now()->subMinutes(31)->getTimestamp());

        $coordinator->check();
        $coordinator->check();

        $failureLogs = Event::dispatched(MessageLogged::class)
            ->filter(fn (array $arguments): bool => $arguments[0]->message === 'Worker drain check failed; leaving the task as it is');

        expect($failureLogs)->toHaveCount(1);

        Exceptions::assertReported(WorkerDrainOverdueException::class);
    });

    it('keeps retrying a release that has started while scale-in checks fail', function () use ($drainFixture, $wasLogged): void {
        [$coordinator, $state, $ecs, $queueAutoscale, $protector] = $drainFixture();
        $state->start(WorkerDrainReason::ScaleIn);
        $state->markProtectionReleaseStarted();
        $ecs->allows('describeService')->andThrow(new AwsException('Throttling', new Command('DescribeServices')));
        $queueAutoscale->allows('isRunning')->andReturnFalse();
        $queueAutoscale->allows('workerProcessIds')->andReturn([]);
        $protector->expects('release')->once()->andReturnTrue();

        $coordinator->check();

        expect($state->isProtectionReleased())->toBeTrue()
            ->and($wasLogged('Worker drain check failed; leaving the task as it is'))->toBeTrue();
    });

    it('does not start releasing protection while scale-in checks fail', function () use ($drainFixture): void {
        [$coordinator, $state, $ecs, $queueAutoscale, $protector] = $drainFixture();
        $state->start(WorkerDrainReason::ScaleIn);
        $ecs->allows('describeService')->andThrow(new AwsException('Throttling', new Command('DescribeServices')));
        $queueAutoscale->allows('isRunning')->andReturnFalse();
        $queueAutoscale->allows('workerProcessIds')->andReturn([]);
        $protector->expects('release')->never();

        $coordinator->check();

        expect($state->isProtectionReleaseStarted())->toBeFalse();
    });
});

describe('stuck drains', function () use ($drainFixture, $directory, $wasLogged): void {
    it('reports a drain that has outlived the healthcheck limit, once', function () use ($drainFixture, $directory, $wasLogged): void {
        Exceptions::fake();

        [$coordinator, $state, , $queueAutoscale] = $drainFixture();
        $state->start(WorkerDrainReason::ScaleIn);
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        $coordinator->check();

        Exceptions::assertNothingReported();

        touch($directory . '/' . WorkerDrainState::FILENAME, now()->subMinutes(31)->getTimestamp());

        $coordinator->check();
        $coordinator->check();

        Exceptions::assertReportedCount(1);
        Exceptions::assertReported(WorkerDrainOverdueException::class);

        expect($wasLogged(WorkerDrainOverdueException::make(WorkerDrainReason::ScaleIn, 30, false)->getMessage()))->toBeTrue();
    });

    it('reports a later drain that becomes overdue too, when the drains were started and cancelled by another process', function () use ($drainFixture, $directory): void {
        Exceptions::fake();

        [$coordinator, $state, , $queueAutoscale] = $drainFixture();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        // As `ecs:worker-drain` would, in its own process: drain, cancel, then drain again.
        $state->start(WorkerDrainReason::Manual);
        touch($directory . '/' . WorkerDrainState::FILENAME, now()->subMinutes(40)->getTimestamp());

        $coordinator->check();

        $state->clear();
        $state->start(WorkerDrainReason::Manual);
        touch($directory . '/' . WorkerDrainState::FILENAME, now()->subMinutes(31)->getTimestamp());

        $coordinator->check();
        $coordinator->check();

        Exceptions::assertReportedCount(2);
    });
});

describe('manual drain', function () use ($drainFixture, $directory, $serviceState, $holdDrainLock, $writeDrainFile): void {
    it('drains on request and takes jobs again when cancelled', function () use ($drainFixture): void {
        [$coordinator, $state, , $queueAutoscale] = $drainFixture();
        $queueAutoscale->expects('stop')->once();
        $queueAutoscale->expects('start')->once();

        expect($coordinator->drainManually())->toBeTrue()
            ->and($state->reason())->toBe(WorkerDrainReason::Manual)
            ->and($coordinator->resume())->toBeTrue()
            ->and($state->isDraining())->toBeFalse();
    });

    it('leaves a drain that is already under way as it is', function (WorkerDrainReason $reason, bool $isProtectionReleased) use ($drainFixture): void {
        [$coordinator, $state, , $queueAutoscale] = $drainFixture();
        $state->start($reason);

        if ($isProtectionReleased) {
            $state->markProtectionReleased();
        }

        $queueAutoscale->expects('stop')->never();

        expect($coordinator->drainManually())->toBeFalse()
            ->and($state->reason())->toBe($reason)
            ->and($state->isProtectionReleased())->toBe($isProtectionReleased);
    })->with([
        'a deployment drain' => [WorkerDrainReason::Deployment, false],
        'a drain that released protection' => [WorkerDrainReason::Manual, true],
    ]);

    it('waits for protection being released to finish before cancelling, then refuses', function () use ($drainFixture, $holdDrainLock, $writeDrainFile): void {
        [$coordinator, $state, , $queueAutoscale] = $drainFixture();
        $state->start(WorkerDrainReason::Manual);
        $queueAutoscale->expects('start')->never();

        // Stands in for the drain watcher part-way through releasing protection: it holds the drain lock, then records the release.
        $watcher = $holdDrainLock($writeDrainFile(['reason' => WorkerDrainReason::Manual->value, 'protection_released' => true]));

        expect($coordinator->resume())->toBeFalse()
            ->and($watcher->wait()->successful())->toBeTrue()
            ->and($state->isProtectionReleased())->toBeTrue();
    });

    it('refuses to cancel once protection was released', function () use ($drainFixture): void {
        [$coordinator, $state, , $queueAutoscale] = $drainFixture();
        $state->start(WorkerDrainReason::Manual);
        $state->markProtectionReleased();
        $queueAutoscale->expects('start')->never();

        expect($coordinator->resume())->toBeFalse()
            ->and($state->reason())->toBe(WorkerDrainReason::Manual);
    });

    it('has nothing to cancel when not draining', function () use ($drainFixture): void {
        [$coordinator, , , $queueAutoscale] = $drainFixture();
        $queueAutoscale->expects('start')->never();

        expect($coordinator->resume())->toBeTrue();
    });

    it('does not start the workers again when the drain file cannot be removed', function () use ($drainFixture, $directory): void {
        [$coordinator, $state, , $queueAutoscale] = $drainFixture();
        $state->start(WorkerDrainReason::Manual);
        $queueAutoscale->expects('start')->never();

        // The drain lock file must already exist, as it does once any drain has started.
        touch($directory . '/' . WorkerDrainState::LOCK_FILENAME);
        chmod($directory, 0555);

        try {
            expect(fn (): bool => $coordinator->resume())->toThrow(RuntimeException::class);
        } finally {
            chmod($directory, 0755);
        }

        expect($state->reason())->toBe(WorkerDrainReason::Manual);
    })->skip(fn (): bool => posix_geteuid() === 0, 'Root can write to a read-only directory.');

    it('keeps the drain, with its start time, when the workers cannot be started again', function () use ($drainFixture, $directory): void {
        [$coordinator, $state, , $queueAutoscale] = $drainFixture();
        $state->start(WorkerDrainReason::Manual);

        $startedAt = now()->subMinutes(10)->getTimestamp();
        touch($directory . '/' . WorkerDrainState::FILENAME, $startedAt);

        $queueAutoscale->expects('start')->andThrow(new RuntimeException('s6-svc failed'));

        expect(fn (): bool => $coordinator->resume())->toThrow(RuntimeException::class, 's6-svc failed')
            ->and($state->reason())->toBe(WorkerDrainReason::Manual)
            ->and($state->startedAt()?->getTimestamp())->toBe($startedAt);
    });

    it('surfaces the start failure when the drain cannot be put back either', function () use ($drainFixture, $directory): void {
        [$coordinator, $state, , $queueAutoscale] = $drainFixture();
        $state->start(WorkerDrainReason::Manual);

        $queueAutoscale->expects('start')->andReturnUsing(function () use ($directory): never {
            chmod($directory, 0555);

            throw new RuntimeException('s6-svc failed');
        });

        try {
            expect(fn (): bool => $coordinator->resume())->toThrow(RuntimeException::class, 's6-svc failed');
        } finally {
            chmod($directory, 0755);
        }

        expect($state->isDraining())->toBeFalse();
    })->skip(fn (): bool => posix_geteuid() === 0, 'Root can write to a read-only directory.');

    it('does not start an automatic drain over a drain started by hand while it was deciding', function () use ($drainFixture, $serviceState, $directory, $holdDrainLock, $writeDrainFile): void {
        [$coordinator, $state, $ecs, $queueAutoscale] = $drainFixture();
        $queueAutoscale->expects('stop')->never();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        $readMarker = "{$directory}/read";
        $reads = 0;

        // The second check would start the deployment drain, so that is the one `ecs:worker-drain` lands in.
        $ecs->allows('describeService')->andReturnUsing(function () use ($readMarker, $serviceState, &$reads): EcsServiceState {
            if (++$reads === 2) {
                touch($readMarker);
            }

            return $serviceState(primaryDeploymentId: 'ecs-svc/newer', deploymentCount: 2);
        });

        // Stands in for `ecs:worker-drain`: once the check has read the drain state, it records a manual drain under the lock.
        $command = $holdDrainLock($writeDrainFile(['reason' => WorkerDrainReason::Manual->value, 'protection_released' => false]), afterMarker: $readMarker);

        $coordinator->check();

        expect($state->isDraining())->toBeFalse();

        $coordinator->check();

        expect($command->wait()->successful())->toBeTrue()
            ->and($state->reason())->toBe(WorkerDrainReason::Manual);

        // As when that drain is cancelled straight away: the next check alone must not start a deployment drain.
        $state->clear();

        $coordinator->check();

        expect($state->isDraining())->toBeFalse();
    });

    it('does not cancel a drain started by hand while it was deciding to cancel a scale-in drain', function () use ($drainFixture, $directory, $serviceState, $holdDrainLock, $writeDrainFile): void {
        [$coordinator, $state, $ecs, $queueAutoscale, , $claims] = $drainFixture();
        $state->start(WorkerDrainReason::ScaleIn);
        $ecs->allows('runningTaskArns')->andReturn(['task-a', 'task-b']);
        $claims->allows('reconcile')->andReturnFalse();
        $queueAutoscale->expects('start')->never();
        $queueAutoscale->allows('isRunning')->andReturnTrue();

        $readMarker = "{$directory}/read";

        $ecs->allows('describeService')->andReturnUsing(function () use ($readMarker, $serviceState): EcsServiceState {
            touch($readMarker);

            return $serviceState();
        });

        // Stands in for `ecs:worker-drain --cancel` followed by `ecs:worker-drain`, landing after the check read the scale-in drain.
        $command = $holdDrainLock($writeDrainFile(['reason' => WorkerDrainReason::Manual->value, 'protection_released' => false]), afterMarker: $readMarker);

        $coordinator->check();

        expect($command->wait()->successful())->toBeTrue()
            ->and($state->reason())->toBe(WorkerDrainReason::Manual);
    });
});

describe('cancelling while protection is released', function () use ($drainFixture, $directory, $serviceState, $holdDrainLock): void {
    it('does not release protection for a drain cancelled while it waited for the lock', function () use ($drainFixture, $directory, $serviceState, $holdDrainLock): void {
        [$coordinator, $state, $ecs, $queueAutoscale, $protector, $claims] = $drainFixture();
        // A scale-in drain scale-in still needs, so the check reads ECS (and signals) before it finishes the drain.
        $state->start(WorkerDrainReason::ScaleIn);
        $ecs->allows('runningTaskArns')->andReturn(['task-a', 'task-b']);
        $claims->allows('reconcile')->andReturnTrue();
        $queueAutoscale->allows('isRunning')->andReturnFalse();
        $queueAutoscale->allows('workerProcessIds')->andReturn([]);
        $protector->expects('release')->never();

        $readMarker = "{$directory}/read";

        $ecs->allows('describeService')->andReturnUsing(function () use ($readMarker, $serviceState): EcsServiceState {
            touch($readMarker);

            return $serviceState();
        });

        // Stands in for `ecs:worker-drain --cancel`: once the check is under way, it clears the drain under the lock.
        $command = $holdDrainLock(sprintf('unlink(%s);', var_export($directory . '/' . WorkerDrainState::FILENAME, true)), afterMarker: $readMarker);

        $coordinator->check();

        expect($command->wait()->successful())->toBeTrue()
            ->and($state->isDraining())->toBeFalse();
    });
});
