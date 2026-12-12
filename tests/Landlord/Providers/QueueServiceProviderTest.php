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

use App\Models\Tenant;
use App\Queue\TenantFairSqsQueue;
use Cbox\LaravelQueueAutoscale\Configuration\AutoscaleConfiguration;
use Cbox\LaravelQueueAutoscale\Diagnostics\QueueDiscovery;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

it('resolves the `sqs` connection to the tenant fair SQS queue', function (): void {
    expect(Queue::connection('sqs'))->toBeInstanceOf(TenantFairSqsQueue::class);
});

it('discovers workable custom queue connections without excluding the sync queue name', function (): void {
    config(['queue-autoscale.queues' => []]);

    $discovery = new class () extends QueueDiscovery {
        protected function fromMetrics(): array
        {
            return [
                'background:sync' => ['connection' => 'background', 'queue' => 'sync'],
                'sqs:jobs' => ['connection' => 'sqs', 'queue' => 'jobs'],
            ];
        }
    };

    expect(AutoscaleConfiguration::isExcluded('sync'))->toBeFalse()
        ->and($discovery->names())->toBe(['jobs'])
        ->and($discovery->namesOnDriver('sqs'))->toBe(['jobs']);
});

it('stamps `pushedAt` on job payloads', function (): void {
    $payload = null;

    Event::listen(JobProcessing::class, function (JobProcessing $event) use (&$payload): void {
        $payload = $event->job->payload();
    });

    $job = CallQueuedClosure::create(static fn (): null => null);

    $pushStartedAt = microtime(true);

    Tenant::query()->first()->execute(fn () => Queue::connection('sync')->push($job));

    expect($payload['pushedAt'])->toBeFloat()
        ->and($payload['pushedAt'])->toBeGreaterThanOrEqual($pushStartedAt)
        ->and($payload['pushedAt'])->toBeLessThanOrEqual(microtime(true));
});
