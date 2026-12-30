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

namespace App\Support\Ecs;

use Carbon\CarbonImmutable;

readonly class EcsServiceState
{
    /**
     * @param int $runningCount Includes tasks ECS is already stopping.
     * @param int $pendingCount How many of the service's tasks are still starting.
     * @param ?int $maximumPercent The most tasks ECS runs during a deployment, as a percentage of the desired count.
     * @param int $primaryDesiredCount How many tasks the primary deployment is starting.
     * @param int $primaryRunningCount How many of those are running.
     * @param array<string, CarbonImmutable> $deploymentsCreatedAt Every listed deployment's creation time, by ID.
     * @param list<string> $failedDeploymentIds Listed deployments the circuit breaker marked as failed.
     */
    public function __construct(
        public string $primaryDeploymentId,
        public int $deploymentCount,
        public int $desiredCount,
        public int $runningCount,
        public int $pendingCount,
        public ?int $maximumPercent,
        public int $primaryDesiredCount,
        public int $primaryRunningCount,
        public array $deploymentsCreatedAt,
        public array $failedDeploymentIds,
    ) {}

    /**
     * Whether the tasks of the given deployment, which another deployment has replaced, can stop taking jobs: once the
     * primary deployment's tasks are running, or, when protected tasks leave ECS no room to start them, once this is
     * the oldest deployment left, so the rollout can go on. That may leave no task taking jobs until the new tasks
     * start, as when the service is scaled down during a deployment, but never stalls the rollout.
     */
    public function canDrain(string $deploymentId, bool $isKnownSuperseded = false): bool
    {
        if (! $this->hasReplaced($deploymentId, $isKnownSuperseded)) {
            return false;
        }

        return $this->areReplacementsRunning() || ($this->isRolloutBlocked() && $this->isOldestReplaced($deploymentId));
    }

    /**
     * Whether another deployment has taken over from the given one, which must still be listed: a newer deployment
     * (listed now, or seen in an earlier read when `$isKnownSuperseded`, as ECS stops listing a failed deployment once
     * it has no tasks), or an older one the circuit breaker rolled back to after the given one failed. An ECS read that
     * has not caught up with a new deployment lists it as the newest, or not at all, and never as failed, so it can
     * never make a new task look replaced.
     */
    public function hasReplaced(string $deploymentId, bool $isKnownSuperseded = false): bool
    {
        if (($deploymentId === $this->primaryDeploymentId) || (! array_key_exists($deploymentId, $this->deploymentsCreatedAt))) {
            return false;
        }

        return $isKnownSuperseded
            || in_array($deploymentId, $this->failedDeploymentIds, strict: true)
            || $this->hasNewerDeploymentThan($deploymentId);
    }

    /**
     * Whether a deployment created after the given one is listed.
     */
    public function hasNewerDeploymentThan(string $deploymentId): bool
    {
        $createdAt = $this->deploymentsCreatedAt[$deploymentId] ?? null;

        if ($createdAt === null) {
            return false;
        }

        foreach ($this->deploymentsCreatedAt as $otherCreatedAt) {
            if ($otherCreatedAt->isAfter($createdAt)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether every task the primary deployment is starting is running, so replaced tasks can stop taking jobs without
     * leaving the service with no workers. A new primary deployment can briefly report no tasks at all, so unless the
     * service itself wants none, at least one must be running. A primary deployment the circuit breaker failed starts
     * no more tasks, so its tasks never count.
     */
    public function areReplacementsRunning(): bool
    {
        if (($this->desiredCount > 0) && ($this->isPrimaryFailed() || ($this->primaryRunningCount === 0))) {
            return false;
        }

        return $this->primaryRunningCount >= $this->primaryDesiredCount;
    }

    /**
     * Whether the replacements are not running but the service already has as many tasks running as ECS allows during
     * a deployment, so ECS cannot start them until replaced tasks stop. A primary deployment ECS has no room for can
     * report that it wants no tasks at all. While ECS is starting any task, the rollout is still moving, and those
     * tasks may be the only ones that take jobs once replaced tasks stop.
     */
    public function isRolloutBlocked(): bool
    {
        if (($this->maximumPercent === null) || $this->isPrimaryFailed() || ($this->pendingCount > 0)) {
            return false;
        }

        if ($this->areReplacementsRunning()) {
            return false;
        }

        return $this->runningCount >= intdiv($this->desiredCount * $this->maximumPercent, 100);
    }

    /**
     * Whether the given deployment is the oldest listed deployment other than the primary one.
     */
    public function isOldestReplaced(string $deploymentId): bool
    {
        $createdAt = $this->deploymentsCreatedAt[$deploymentId] ?? null;

        if (($createdAt === null) || ($deploymentId === $this->primaryDeploymentId)) {
            return false;
        }

        foreach ($this->deploymentsCreatedAt as $otherDeploymentId => $otherCreatedAt) {
            if (($otherDeploymentId !== $this->primaryDeploymentId) && $otherCreatedAt->isBefore($createdAt)) {
                return false;
            }
        }

        return true;
    }

    private function isPrimaryFailed(): bool
    {
        return in_array($this->primaryDeploymentId, $this->failedDeploymentIds, strict: true);
    }
}
