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

namespace App\Support\Ecs;

use App\Enums\WorkerDrainReason;
use App\Exceptions\WorkerDrainOverdueException;
use App\Support\QueueAutoscale\QueueAutoscaleService;
use Aws\Exception\AwsException;
use Carbon\CarbonImmutable;
use Cbox\LaravelQueueAutoscale\Configuration\AutoscaleConfiguration;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Drains this worker task when ECS wants it gone: another deployment has replaced its own and every task of that
 * deployment is running (or protected tasks leave ECS no room to start them), or scale-in wants fewer tasks while every
 * task is protected. Once no worker is left, it releases the task's scale-in protection so ECS stops it. A scale-in
 * drain that is no longer needed is cancelled and the task takes jobs again, as is a deployment drain if a rollback
 * makes the task's deployment primary again before protection release starts.
 *
 * Any failure leaves the task as it is: protected, and never cutting off a job.
 */
class WorkerDrainCoordinator
{
    private const int EXCESS_CONFIRMATION_SECONDS = 30;

    // ECS reads catch up within seconds, so after this long a read can no longer predate a rollback that started the task.
    public const int STARTUP_SECONDS = 60;

    private ?EcsTaskIdentity $task = null;

    // The primary deployment the last check saw replacing this task's deployment.
    private ?string $replacedBy = null;

    // Whether any check has listed a deployment newer than this task's own, so it really was superseded, even if ECS
    // has since stopped listing that deployment (as after it failed and was rolled back).
    private bool $hasSeenNewerDeployment = false;

    // Whether the last check saw this task's deployment primary again during its deployment drain, as after a rollback.
    private bool $isOwnDeploymentPrimaryAgain = false;

    private ?CarbonImmutable $excessSince = null;

    private ?string $lastFailure = null;

    // The start time of the drain last reported overdue, so each drain is reported once.
    private ?int $reportedOverdueDrainStartedAt = null;

    private readonly CarbonImmutable $startedAt;

    public function __construct(
        private readonly EcsWorkerServiceClient $ecs,
        private readonly WorkerDrainState $state,
        private readonly QueueAutoscaleService $queueAutoscale,
        private readonly EcsTaskProtector $protector,
        private readonly ScaleInDrainClaims $claims,
    ) {
        $this->startedAt = CarbonImmutable::now();
    }

    public function check(): void
    {
        $exception = $this->attempt($this->evaluate(...));

        if ($this->state->isDraining()) {
            // A release that has already started is retried even when the check above failed, as protection may already
            // be gone and asking again is harmless. Otherwise a failed check leaves the drain as it is, and so does a
            // check that saw the task's deployment primary again, so the next one can still undo the drain.
            if ($this->state->isProtectionReleaseStarted() || (($exception === null) && (! $this->isOwnDeploymentPrimaryAgain))) {
                $finishException = $this->attempt($this->finishDrain(...));
                $exception ??= $finishException;
            }

            $this->reportOverdueDrain();
        }

        // A failed check breaks the run of checks that starting or undoing a deployment drain, or confirming excess
        // tasks for scale-in, needs.
        if ($exception !== null) {
            $this->replacedBy = null;
            $this->isOwnDeploymentPrimaryAgain = false;
            $this->excessSince = null;
        }

        $this->noteOutcome($exception);
    }

    public function isDraining(): bool
    {
        return $this->state->isDraining();
    }

    /**
     * Returns false, leaving the drain as it is, when the task is already draining: starting again would replace the
     * reason and release state that decide whether the drain can be cancelled.
     */
    public function drainManually(): bool
    {
        return $this->state->whileLocked(function (): bool {
            if ($this->state->isDraining()) {
                return false;
            }

            $this->drain(WorkerDrainReason::Manual);

            return true;
        });
    }

    /**
     * Returns false for a drain that cannot be cancelled: a deployment drain, or one that has started releasing
     * protection, so ECS may already be stopping the task.
     */
    public function resume(): bool
    {
        // Under the drain lock, so protection cannot be released between these checks and the workers starting again.
        return $this->state->whileLocked(fn (): bool => $this->cancelDrain());
    }

    /**
     * Callers must hold the drain lock.
     */
    private function cancelDrain(): bool
    {
        $reason = $this->state->reason();

        if ($reason === null) {
            return true;
        }

        if (($reason === WorkerDrainReason::Deployment) || $this->state->isProtectionReleaseStarted()) {
            return false;
        }

        $this->restartWorkers($reason, 'Worker task drain cancelled; taking jobs again');

        return true;
    }

    /**
     * Callers must hold the drain lock, and have checked that protection release has not started.
     */
    private function restartWorkers(WorkerDrainReason $reason, string $message): void
    {
        $startedAt = $this->state->startedAt();

        // Removed before the workers start, so a drain file that cannot be removed leaves the task drained rather than
        // running workers under a drain that later `ecs:worker-drain` calls would take as already under way.
        $this->state->clear();

        try {
            $this->queueAutoscale->start();
        } catch (Throwable $exception) {
            // The start failure is the one to surface; a drain file that cannot be put back leaves the task without
            // workers, which the health check catches.
            rescue(fn () => $this->state->start($reason, $startedAt), report: false);

            throw $exception;
        }

        $this->log()->info($message, ['reason' => $reason->value]);
    }

    /**
     * @param callable(): void $step
     */
    private function attempt(callable $step): ?Throwable
    {
        try {
            $step();

            return null;
        } catch (Throwable $exception) {
            return $exception;
        }
    }

    private function noteOutcome(?Throwable $exception): void
    {
        if ($exception === null) {
            if ($this->lastFailure !== null) {
                $this->log()->info('Worker drain checks are working again');

                $this->lastFailure = null;
            }

            return;
        }

        $failure = $exception::class . ':' . (($exception instanceof AwsException) ? $exception->getAwsErrorCode() : '');

        // The same failure would otherwise be logged on every check until it is fixed.
        if ($failure !== $this->lastFailure) {
            $this->log()->warning('Worker drain check failed; leaving the task as it is', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
        }

        $this->lastFailure = $failure;
    }

    private function evaluate(): void
    {
        // Excess only counts as lasting when consecutive checks reach the scale-in decision and see it, so any other
        // outcome (a drain, a replaced deployment, or a failure part-way) starts timing it again.
        $excessSince = $this->excessSince;
        $this->excessSince = null;

        $reason = $this->state->reason();

        if ($reason === WorkerDrainReason::Deployment) {
            // Starting a deployment drain after this one ends needs two fresh checks in a row.
            $this->replacedBy = null;

            $this->undoDeploymentDrainIfRolledBack();

            return;
        }

        $this->isOwnDeploymentPrimaryAgain = false;

        // Only a scale-in drain can become unnecessary; a manual drain runs until it is cancelled.
        if (($reason === WorkerDrainReason::Manual) || $this->state->isAwaitingReplacement()) {
            // Starting a deployment drain after this one ends needs two fresh checks in a row.
            $this->replacedBy = null;

            return;
        }

        // A release whose outcome was never recorded counts, as ECS may already be stopping the task.
        $isReleased = $this->state->isProtectionReleaseStarted();

        $task = $this->task ??= $this->ecs->identifyCurrentTask();

        if ($task === null) {
            return;
        }

        $service = $this->ecs->describeService($task);

        $this->hasSeenNewerDeployment = $this->hasSeenNewerDeployment || $service->hasNewerDeploymentThan($task->startedBy);

        if ($service->primaryDeploymentId !== $task->startedBy) {
            // A deployment drain can only be undone by a rollback, so the task's deployment must really have been
            // replaced, it must be safe to stop taking jobs, and both must be seen on two checks in a row by the same
            // primary deployment. A task started moments ago by a rollback could otherwise drain on reads from before
            // the rollback.
            if ((! $service->canDrain($task->startedBy, $this->hasSeenNewerDeployment)) || $this->startedAt->addSeconds(self::STARTUP_SECONDS)->isFuture()) {
                $this->replacedBy = null;

                return;
            }

            if ($this->replacedBy !== $service->primaryDeploymentId) {
                $this->replacedBy = $service->primaryDeploymentId;

                return;
            }

            // A task that has released protection is already free for the deployment to stop.
            if (! $isReleased) {
                $this->drainUnlessChanged($reason, $isReleased, WorkerDrainReason::Deployment, [
                    'started_by' => $task->startedBy,
                    'primary_deployment' => $service->primaryDeploymentId,
                ]);
            }

            return;
        }

        $this->replacedBy = null;

        if ($service->deploymentCount !== 1) {
            return;
        }

        $isClaimed = $reason === WorkerDrainReason::ScaleIn;

        // Listing tasks costs another rate-limited API call, so only do it when scale-in could need this task.
        $runningTaskArns = ($isClaimed || ($service->runningCount > $service->desiredCount))
            ? $this->ecs->runningTaskArns($task)
            : null;

        // ECS is already stopping this task, so changing course now could start a job it would cut off.
        if (($runningTaskArns !== null) && (! in_array($task->taskArn, $runningTaskArns, strict: true))) {
            return;
        }

        $excess = ($runningTaskArns === null) ? 0 : (count($runningTaskArns) - $service->desiredCount);

        $stoppableTaskArns = [];

        // ECS stops unprotected tasks itself, and runs an extra task while it replaces an unhealthy one, so neither needs a drain.
        if (($runningTaskArns !== null) && ($excess > 0)) {
            $stoppableTaskArns = $this->ecs->stoppableTaskArns($task, array_values(array_diff($runningTaskArns, [$task->taskArn])));
            $excess -= count($stoppableTaskArns);
        }

        if ($excess > 0) {
            $this->excessSince = $excessSince ?? CarbonImmutable::now();
        }

        // ECS needs a moment to pick an unprotected task to stop, so only excess that persists means every task is protected.
        $isExcessConfirmed = $this->excessSince?->addSeconds(self::EXCESS_CONFIRMATION_SECONDS)->isPast() ?? false;

        // Tasks ECS can stop itself are already left out of the excess, so they must not hold a drain slot too: a task
        // that has drained and released its protection would otherwise count twice and cancel a drain still needed.
        $shouldDrain = $this->claims->reconcile(
            $task,
            $this->protector->protectedUntil(),
            ($runningTaskArns === null) ? null : array_values(array_diff($runningTaskArns, $stoppableTaskArns)),
            ($isClaimed || $isExcessConfirmed) ? $excess : 0,
            $isClaimed,
        );

        if ($shouldDrain && (! $isClaimed)) {
            $this->drainUnlessChanged($reason, $isReleased, WorkerDrainReason::ScaleIn, [
                'desired_count' => $service->desiredCount,
                'running_count' => $runningTaskArns === null ? $service->runningCount : count($runningTaskArns),
            ]);
        } elseif ((! $shouldDrain) && $isClaimed) {
            if ($isReleased) {
                $this->replaceIdleTask();
            } else {
                $this->resumeUnlessChanged($reason, $isReleased);
            }
        }
    }

    /**
     * A deployment drain otherwise runs to the end, but if the circuit breaker rolls back to this task's deployment, the
     * task must not leave the service short of workers. Before protection release starts, it takes jobs again. After,
     * ECS may already be stopping it, so instead its healthcheck fails and ECS replaces it with a task that takes jobs.
     * As with starting the drain, its deployment must be seen as primary on two checks in a row.
     */
    private function undoDeploymentDrainIfRolledBack(): void
    {
        if ($this->state->isAwaitingReplacement()) {
            $this->isOwnDeploymentPrimaryAgain = false;

            return;
        }

        $task = $this->task ??= $this->ecs->identifyCurrentTask();

        // ECS started this drain, so a task it cannot identify now is a failed check, not one to finish the drain on.
        if ($task === null) {
            throw new RuntimeException('The worker task could not be identified to check for a rollback.');
        }

        $service = $this->ecs->describeService($task);

        $this->hasSeenNewerDeployment = $this->hasSeenNewerDeployment || $service->hasNewerDeploymentThan($task->startedBy);

        if ($service->primaryDeploymentId !== $task->startedBy) {
            $this->isOwnDeploymentPrimaryAgain = false;

            return;
        }

        if (! $this->isOwnDeploymentPrimaryAgain) {
            $this->isOwnDeploymentPrimaryAgain = true;

            return;
        }

        $this->isOwnDeploymentPrimaryAgain = false;

        // Under the drain lock, and checked again, so the workers cannot start once protection release has started.
        $this->state->whileLocked(function (): void {
            if (($this->state->reason() !== WorkerDrainReason::Deployment) || $this->state->isAwaitingReplacement()) {
                return;
            }

            if ($this->state->isProtectionReleaseStarted()) {
                $this->state->markForReplacement();

                $this->log()->info('Drained worker task\'s deployment is primary again after a rollback; failing its healthcheck so ECS replaces it');

                return;
            }

            $this->restartWorkers(WorkerDrainReason::Deployment, 'Worker task deployment drain undone after a rollback; taking jobs again');
        });
    }

    /**
     * Cancels a scale-in drain no longer needed, under the drain lock. If the drain changed since this check read it
     * (cancelled and started again by hand), it does nothing and the next check decides again.
     */
    private function resumeUnlessChanged(?WorkerDrainReason $readReason, bool $wasReleased): void
    {
        $this->state->whileLocked(function () use ($readReason, $wasReleased): void {
            if (($this->state->reason() !== $readReason) || ($this->state->isProtectionReleaseStarted() !== $wasReleased)) {
                return;
            }

            $this->cancelDrain();
        });
    }

    /**
     * ECS may already be stopping a task that released protection, so instead of taking jobs again it is replaced.
     */
    private function replaceIdleTask(): void
    {
        $this->state->markForReplacement();

        $this->log()->info('Drained worker task is no longer needed; failing its healthcheck so ECS replaces it');
    }

    /**
     * Starts an automatic drain under the drain lock, so it cannot interleave with `ecs:worker-drain`. If the drain
     * changed since this check read it (started or cancelled by hand), it does nothing and the next check decides again.
     *
     * @param array<string, mixed> $context
     */
    private function drainUnlessChanged(?WorkerDrainReason $readReason, bool $wasReleased, WorkerDrainReason $reason, array $context): void
    {
        $this->state->whileLocked(function () use ($readReason, $wasReleased, $reason, $context): void {
            // A drain changed by hand since this check began is left as it is, and a deployment drain after it needs
            // two fresh checks in a row.
            if (($this->state->reason() !== $readReason) || ($this->state->isProtectionReleaseStarted() !== $wasReleased)) {
                $this->replacedBy = null;

                return;
            }

            $this->drain($reason, $context);
        });
    }

    /**
     * Callers must hold the drain lock.
     *
     * @param array<string, mixed> $context
     */
    private function drain(WorkerDrainReason $reason, array $context = []): void
    {
        // A deployment can take over a scale-in drain. It keeps the drain's start time, so the healthcheck still
        // replaces a task stuck draining 30 minutes after it first stopped taking jobs.
        $previousReason = $this->state->reason();
        $startedAt = ($previousReason === null) ? null : $this->state->startedAt();

        $this->state->start($reason, $startedAt);

        try {
            $this->queueAutoscale->stop();
        } catch (Throwable $exception) {
            // The stop failure is the one to surface; a drain file left behind is reported as overdue later. A drain
            // that was already under way is put back, as its workers may still be finishing jobs, and without a drain
            // file the healthcheck would fail and ECS could replace the task under them.
            rescue(function () use ($previousReason, $startedAt): void {
                if ($previousReason === null) {
                    $this->state->clear();
                } else {
                    $this->state->start($previousReason, $startedAt);
                }
            }, report: false);

            throw $exception;
        }

        $this->log()->info('Worker task draining: taking no new jobs and finishing the ones it has', [
            'reason' => $reason->value,
            ...$context,
        ]);
    }

    private function finishDrain(): void
    {
        // Under the drain lock, so a cancelled drain cannot restart the workers while protection is being released.
        $this->state->whileLocked(function (): void {
            // A drain cancelled while this waited for the lock has nothing left to finish.
            if ((! $this->state->isDraining()) || $this->state->isProtectionReleased()) {
                return;
            }

            // The manager is still waiting for its workers to finish their jobs.
            if ($this->queueAutoscale->isRunning()) {
                return;
            }

            // Workers that outlived their manager would otherwise keep taking jobs.
            if ($this->queueAutoscale->workerProcessIds() !== []) {
                $this->queueAutoscale->terminateWorkers();

                return;
            }

            // Recorded before ECS is asked, so the drain can no longer be cancelled once protection may be gone, even if
            // the release itself is never recorded. Until it is, each check asks ECS again, which is harmless. Only
            // written once, so a drain file that can no longer be written does not stop the release being retried.
            if (! $this->state->isProtectionReleaseStarted()) {
                $this->state->markProtectionReleaseStarted();
            }

            // A refusal or failure is thrown and handled as a failed check: logged once, then again when it recovers.
            $this->protector->release();

            $this->state->markProtectionReleased();

            $this->log()->info('Worker task drained and released its scale-in protection', [
                'reason' => $this->state->reason()?->value,
            ]);
        });
    }

    private function reportOverdueDrain(): void
    {
        $startedAt = $this->state->startedAt()?->getTimestamp();

        // Remembered by start time, as drains started and cancelled by `ecs:worker-drain` happen in another process.
        if (($startedAt === null) || ($startedAt === $this->reportedOverdueDrainStartedAt) || $this->state->isAwaitingReplacement() || (! $this->state->isOverdue())) {
            return;
        }

        $this->reportedOverdueDrainStartedAt = $startedAt;

        $exception = WorkerDrainOverdueException::make(
            $this->state->reason(),
            WorkerDrainState::MAX_DRAIN_MINUTES,
            $this->state->isProtectionReleased(),
        );

        $this->log()->error($exception->getMessage());

        report($exception);
    }

    private function log(): LoggerInterface
    {
        return Log::channel(AutoscaleConfiguration::logChannel());
    }
}
