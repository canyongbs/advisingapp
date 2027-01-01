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

namespace App\Support\QueueMonitoring;

use App\Queue\DispatchingTenant;
use Cbox\LaravelQueueMonitor\Actions\Core\RecordJobQueuedAction;
use Cbox\LaravelQueueMonitor\Models\JobMonitor;
use Illuminate\Queue\Events\JobQueued;

/**
 * Records a queued job under the tenant that dispatched it. A job dispatched after commit is only queued once the
 * transaction commits, when another tenant (or none) may be current, and the monitored row is never re-attributed when
 * the job is processed. Bound as `queue-monitor.actions.record_job_queued`, because the package's action is final.
 */
class RecordJobQueuedForDispatchingTenant
{
    public function __construct(
        private readonly RecordJobQueuedAction $recordJobQueued,
        private readonly DispatchingTenant $dispatchingTenant,
    ) {}

    public function execute(JobQueued $event): ?JobMonitor
    {
        $jobMonitor = $this->recordJobQueued->execute($event);

        if ($jobMonitor === null) {
            return null;
        }

        $tenantId = $this->dispatchingTenant->fromPayload($event->payload);

        if ($jobMonitor->getAttribute('tenant_id') !== $tenantId) {
            $jobMonitor->setAttribute('tenant_id', $tenantId);
            $jobMonitor->save();
        }

        return $jobMonitor;
    }
}
