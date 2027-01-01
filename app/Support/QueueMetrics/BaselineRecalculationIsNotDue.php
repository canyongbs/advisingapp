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

namespace App\Support\QueueMetrics;

use Cbox\LaravelQueueMetrics\Repositories\Contracts\BaselineRepository;
use Cbox\LaravelQueueMetrics\Repositories\Contracts\QueueMetricsRepository;
use Illuminate\Support\Facades\Config;

/**
 * Whether the queue metrics baselines were recalculated recently enough for their confidence, so the
 * every-minute `queue-metrics:calculate-baselines` schedule can skip this minute. The more confident a
 * baseline is, the longer it goes between recalculations (`queue-metrics.baseline.intervals`).
 *
 * This is the check the package applies when it schedules the command itself
 * (`LaravelQueueMetricsServiceProvider::scheduleAdaptiveBaselineCalculation()`); the command does not
 * check it, so it has to come with the schedule now that `App\Console\Kernel` registers it instead.
 */
class BaselineRecalculationIsNotDue
{
    public function __construct(
        private readonly QueueMetricsRepository $queues,
        private readonly BaselineRepository $baselines,
    ) {}

    public function __invoke(): bool
    {
        $queues = $this->queues->listQueues();

        if ($queues === []) {
            return false;
        }

        // Like the package, the first discovered queue's baseline stands in for all of them.
        $firstQueue = reset($queues);

        $baseline = $this->baselines->getBaseline($firstQueue['connection'], $firstQueue['queue']);

        if ($baseline === null) {
            return false;
        }

        $intervalMinutes = match (true) {
            $baseline->confidenceScore >= 0.9 => Config::integer('queue-metrics.baseline.intervals.very_high_confidence', 60),
            $baseline->confidenceScore >= 0.7 => Config::integer('queue-metrics.baseline.intervals.high_confidence', 30),
            $baseline->confidenceScore >= 0.5 => Config::integer('queue-metrics.baseline.intervals.medium_confidence', 10),
            default => Config::integer('queue-metrics.baseline.intervals.low_confidence', 5),
        };

        return $baseline->calculatedAt->diffInMinutes(now()) < $intervalMinutes;
    }
}
