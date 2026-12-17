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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$logFailedJobInCurrentContext = function (): string {
    $failedJobId = (string) Str::uuid();

    app('queue.failer')->log('sqs', 'default', json_encode(['uuid' => $failedJobId], JSON_THROW_ON_ERROR), new RuntimeException('Failed.'));

    return $failedJobId;
};

$failedJobExistsOn = function (string $connection, string $failedJobId): bool {
    return DB::connection($connection)->table('failed_jobs')->where('uuid', $failedJobId)->exists();
};

it('records failed jobs in the failed jobs table of whichever tenant or landlord is current', function () use ($logFailedJobInCurrentContext, $failedJobExistsOn): void {
    $tenant = Tenant::query()->first();
    $tenantConnection = config('multitenancy.tenant_database_connection_name');

    $landlordFailedJobId = $logFailedJobInCurrentContext();
    $tenantFailedJobId = $tenant->execute(fn (): string => $logFailedJobInCurrentContext());
    $laterLandlordFailedJobId = $logFailedJobInCurrentContext();

    try {
        expect($failedJobExistsOn('landlord', $landlordFailedJobId))->toBeTrue()
            ->and($failedJobExistsOn('landlord', $laterLandlordFailedJobId))->toBeTrue()
            ->and($failedJobExistsOn('landlord', $tenantFailedJobId))->toBeFalse()
            ->and($tenant->execute(fn (): bool => $failedJobExistsOn($tenantConnection, $tenantFailedJobId)))->toBeTrue();
    } finally {
        $tenant->execute(fn (): bool => app('queue.failer')->forget($tenantFailedJobId));
    }
});
