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
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Checks\QueueCheck;
use Spatie\Health\Checks\Checks\ScheduleCheck;
use Spatie\Health\Facades\Health;
use Spatie\Health\Jobs\HealthQueueJob;

it('wires the schedule and queue heartbeats to the shared health cache store', function (): void {
    $checks = Health::registeredChecks();

    $scheduleCheck = $checks->first(fn (Check $check): bool => $check instanceof ScheduleCheck);
    $queueCheck = $checks->first(fn (Check $check): bool => $check instanceof QueueCheck);

    assert($scheduleCheck instanceof ScheduleCheck);
    assert($queueCheck instanceof QueueCheck);

    expect($scheduleCheck->getCacheStoreName())->toBe('health')
        ->and($queueCheck->getCacheStoreName())->toBe('health');
});

it('keeps the health cache store shared across tenant context', function (): void {
    cache()->store('health')->put('probe', 'value', 60);

    $valueInTenantContext = Tenant::query()->first()->execute(
        fn () => cache()->store('health')->get('probe'),
    );

    // A tenant-prefixed store would return null here; the fixed-prefix store returns the landlord-written value.
    expect($valueInTenantContext)->toBe('value');

    cache()->store('health')->forget('probe');
});

it('processes the queue heartbeat job at the landlord level and writes the shared heartbeat', function (): void {
    // Mirrors the scheduler: without `not_tenant_aware_jobs`, the worker deletes this tenant-less job before it runs.
    Tenant::forgetCurrent();

    $queueCheck = Health::registeredChecks()->first(fn (Check $check): bool => $check instanceof QueueCheck);

    assert($queueCheck instanceof QueueCheck);

    $store = cache()->store($queueCheck->getCacheStoreName());
    $store->forget($queueCheck->getHeartbeatCacheKey('default'));

    $job = new HealthQueueJob($queueCheck);
    $job->onQueue('default');

    dispatch_sync($job);

    expect($store->get($queueCheck->getHeartbeatCacheKey('default')))->not->toBeNull();

    $store->forget($queueCheck->getHeartbeatCacheKey('default'));
});
