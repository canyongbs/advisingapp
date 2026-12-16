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
use App\Support\QueueMonitoring\RecordJobQueuedForDispatchingTenant;
use Cbox\LaravelQueueMonitor\Models\JobMonitor;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Queue\RedisQueue;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/**
 * Pushes a job onto a throwaway Redis queue and returns the `JobQueued` event it raised.
 */
$queueJobForRecording = function (): JobQueued {
    $queue = 'record-job-queued-' . Str::random();
    $queuedEvent = null;

    Event::listen(JobQueued::class, function (JobQueued $event) use (&$queuedEvent): void {
        $queuedEvent = $event;
    });

    $connection = Queue::connection('redis');

    assert($connection instanceof RedisQueue);

    try {
        $connection->push(CallQueuedClosure::create(static fn (): null => null), '', $queue);
    } finally {
        $connection->clear($queue);
    }

    assert($queuedEvent instanceof JobQueued);

    return $queuedEvent;
};

it('records the tenant that dispatched the job when it is queued after that tenant was left', function () use ($queueJobForRecording): void {
    $tenant = Tenant::query()->firstOrFail();

    $event = $tenant->execute(fn (): JobQueued => $queueJobForRecording());

    Tenant::forgetCurrent();

    $jobMonitor = app(RecordJobQueuedForDispatchingTenant::class)->execute($event);

    assert($jobMonitor instanceof JobMonitor);

    expect($jobMonitor->refresh()->getAttribute('tenant_id'))->toBe($tenant->getKey());
});

it('records no tenant for a job dispatched outside any tenant, even when one is current when it is queued', function () use ($queueJobForRecording): void {
    Tenant::forgetCurrent();

    $event = $queueJobForRecording();

    $jobMonitor = Tenant::query()->firstOrFail()->execute(
        fn (): ?JobMonitor => app(RecordJobQueuedForDispatchingTenant::class)->execute($event),
    );

    assert($jobMonitor instanceof JobMonitor);

    expect($jobMonitor->refresh()->getAttribute('tenant_id'))->toBeNull();
});
