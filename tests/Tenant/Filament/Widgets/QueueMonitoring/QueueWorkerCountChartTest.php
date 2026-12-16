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

use App\Filament\Widgets\QueueMonitoring\QueueWorkerCountChart;
use App\Settings\DisplaySettings;
use App\Support\QueueAutoscale\WorkerCountHistory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

use function Tests\asSuperAdmin;

beforeEach(function (): void {
    config(['cache.stores.landlord' => ['driver' => 'array']]);
    Cache::purge('landlord');

    config(['queue.queues' => ['advisingapp-default']]);
});

it('charts each known queue under its name', function (): void {
    $now = now()->getTimestamp();

    app(WorkerCountHistory::class)->record('advisingapp-default', 3, $now - 60);
    app(WorkerCountHistory::class)->record('ad-hoc', 1, $now);

    asSuperAdmin();

    $chart = Livewire::test(QueueWorkerCountChart::class)->instance();

    $data = (fn (): array => $this->getData())->call($chart);

    expect(array_column($data['datasets'], 'label'))->toBe(['advisingapp-default', 'ad-hoc'])
        ->and(array_column($data['datasets'], 'data'))->toBe([[3, null], [null, 1]])
        ->and($data['labels'])->toHaveCount(2);
});

it('labels the chart in the display timezone', function (): void {
    $timestamp = Carbon::parse('2026-12-09 22:01:00', 'UTC')->getTimestamp();

    app(WorkerCountHistory::class)->record('advisingapp-default', 3, $timestamp);

    $settings = app(DisplaySettings::class);
    $settings->timezone = 'America/New_York';
    $settings->save();

    asSuperAdmin();

    $chart = Livewire::test(QueueWorkerCountChart::class)->instance();

    $data = (fn (): array => $this->getData())->call($chart);

    expect($data['labels'])->toBe(['17:01']);

    $settings->timezone = 'America/Los_Angeles';
    $settings->save();

    $data = (fn (): array => $this->getData())->call($chart);

    expect($data['labels'])->toBe(['14:01']);
});
