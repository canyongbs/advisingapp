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

namespace App\Providers;

use App\Support\Ecs\EcsTaskProtector;
use Aws\Ecs\EcsClient;
use Cbox\LaravelQueueAutoscale\Configuration\QueueConfiguration;
use Cbox\LaravelQueueAutoscale\Support\QueueName;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class EcsTaskProtectionServiceProvider extends ServiceProvider
{
    /**
     * A job's timeout bounds how long it can run, so it decides whether the task needs protection.
     */
    public const int PROTECT_THRESHOLD_SECONDS = 100;

    public function register(): void
    {
        // The ECS task role is the only credential source; this client is only used from inside ECS.
        $this->app->bind(EcsClient::class, fn (): EcsClient => new EcsClient([
            'version' => 'latest',
            'region' => Config::string('services.ecs.region'),
            // The SDK waits forever by default, and a hung call would stall the drain watcher's loop.
            'http' => ['connect_timeout' => 5, 'timeout' => 10],
        ]));
    }

    public function boot(): void
    {
        Queue::before(function (JobProcessing $event): void {
            // Jobs run in-process (dispatchSync, and the web container's background connection) are not running on a
            // worker task, and only worker tasks drain and release their protection.
            if ($event->job instanceof SyncJob) {
                return;
            }

            $timeout = $event->job->payload()['timeout'] ?? null;

            // A job without its own timeout still runs under the worker's, which its queue's autoscale profile sets.
            if (! is_int($timeout)) {
                $timeout = rescue(
                    fn (): int => QueueConfiguration::fromConfig(
                        $event->connectionName,
                        QueueName::normalize($event->connectionName, $event->job->getQueue()),
                    )->workers->timeoutSeconds,
                    0,
                );
            }

            if ($timeout >= self::PROTECT_THRESHOLD_SECONDS) {
                app(EcsTaskProtector::class)->protectForJobTimeout($timeout);
            }
        });
    }
}
