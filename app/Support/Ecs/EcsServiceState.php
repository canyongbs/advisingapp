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
     * @param int $primaryDesiredCount How many tasks the primary deployment is starting.
     * @param int $primaryRunningCount How many of those are running.
     * @param array<string, CarbonImmutable> $deploymentsCreatedAt Every listed deployment's creation time, by ID.
     */
    public function __construct(
        public string $primaryDeploymentId,
        public int $deploymentCount,
        public int $desiredCount,
        public int $runningCount,
        public int $primaryDesiredCount,
        public int $primaryRunningCount,
        public array $deploymentsCreatedAt,
    ) {}

    /**
     * Whether a newer deployment has taken over from the given one. The given deployment must be listed and created
     * before the primary one: an ECS read that has not caught up with a new deployment lists it after the primary one,
     * or not at all, so it can never make a new task look replaced.
     */
    public function hasReplaced(string $deploymentId): bool
    {
        if ($deploymentId === $this->primaryDeploymentId) {
            return false;
        }

        $createdAt = $this->deploymentsCreatedAt[$deploymentId] ?? null;
        $primaryCreatedAt = $this->deploymentsCreatedAt[$this->primaryDeploymentId] ?? null;

        return ($createdAt !== null) && ($primaryCreatedAt !== null) && $createdAt->isBefore($primaryCreatedAt);
    }

    /**
     * Whether every task the primary deployment is starting is running, so replaced tasks can stop taking jobs without
     * leaving the service with no workers.
     */
    public function areReplacementsRunning(): bool
    {
        return $this->primaryRunningCount >= $this->primaryDesiredCount;
    }
}
