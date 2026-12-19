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

use App\Support\QueueMetrics\BaselineRecalculationIsNotDue;
use Cbox\LaravelQueueMetrics\DataTransferObjects\BaselineData;
use Cbox\LaravelQueueMetrics\Repositories\Contracts\BaselineRepository;
use Cbox\LaravelQueueMetrics\Repositories\Contracts\QueueMetricsRepository;
use Illuminate\Support\Carbon;

use function Pest\Laravel\freezeTime;

beforeEach(function (): void {
    freezeTime();
});

$discoverQueues = function (array $queues): void {
    $repository = Mockery::mock(QueueMetricsRepository::class);
    $repository->shouldReceive('listQueues')->andReturn($queues);

    app()->instance(QueueMetricsRepository::class, $repository);
};

$storeBaseline = function (?float $confidenceScore, int $minutesAgo = 0): void {
    $baseline = $confidenceScore === null ? null : new BaselineData(
        connection: 'sqs',
        queue: 'default',
        jobClass: 'App\\Jobs\\ExampleJob',
        cpuPercentPerJob: 1.0,
        memoryMbPerJob: 10.0,
        avgDurationMs: 100.0,
        sampleCount: 50,
        confidenceScore: $confidenceScore,
        calculatedAt: Carbon::now()->subMinutes($minutesAgo),
    );

    $repository = Mockery::mock(BaselineRepository::class);
    $repository->shouldReceive('getBaseline')->with('sqs', 'default')->andReturn($baseline);

    app()->instance(BaselineRepository::class, $repository);
};

it('is due while no queue has been discovered', function () use ($discoverQueues): void {
    $discoverQueues([]);

    expect(app(BaselineRecalculationIsNotDue::class)())->toBeFalse();
});

it('is due while the first queue has no baseline', function () use ($discoverQueues, $storeBaseline): void {
    $discoverQueues([['connection' => 'sqs', 'queue' => 'default']]);
    $storeBaseline(null);

    expect(app(BaselineRecalculationIsNotDue::class)())->toBeFalse();
});

it('waits longer between recalculations the more confident the baseline is', function (float $confidenceScore, int $minutesAgo, bool $isNotDue) use ($discoverQueues, $storeBaseline): void {
    $discoverQueues([
        ['connection' => 'sqs', 'queue' => 'default'],
        ['connection' => 'sqs', 'queue' => 'landlord'],
    ]);
    $storeBaseline($confidenceScore, $minutesAgo);

    expect(app(BaselineRecalculationIsNotDue::class)())->toBe($isNotDue);
})->with([
    'low confidence, 4 minutes old' => [0.3, 4, true],
    'low confidence, 5 minutes old' => [0.3, 5, false],
    'medium confidence, 9 minutes old' => [0.5, 9, true],
    'medium confidence, 10 minutes old' => [0.5, 10, false],
    'high confidence, 29 minutes old' => [0.7, 29, true],
    'high confidence, 30 minutes old' => [0.7, 30, false],
    'very high confidence, 59 minutes old' => [0.9, 59, true],
    'very high confidence, 60 minutes old' => [0.9, 60, false],
]);
