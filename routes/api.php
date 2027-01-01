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

use AdvisingApp\Authorization\Http\Controllers\Api\CreateOneTimeLoginUrlController;
use App\Http\Controllers\Api\ShowApidapterConnectionController;
use App\Http\Controllers\UpdateAzureSsoSettingsController;
use App\Http\Controllers\UtilizationMetricsApiController;
use App\Http\Middleware\CheckApidapterKey;
use App\Http\Middleware\CheckOlympusKey;
use Illuminate\Support\Facades\Route;
use Spatie\Health\Http\Controllers\HealthCheckJsonResultsController;

Route::middleware([
    CheckOlympusKey::class,
])->group(function (): void {
    Route::post('/azure-sso/update', UpdateAzureSsoSettingsController::class)
        ->name('azure-sso.update');

    Route::get('/health', HealthCheckJsonResultsController::class)
        ->name('health');

    Route::get('/utilization-metrics', UtilizationMetricsApiController::class)
        ->name('utilization-metrics');

    Route::post('/one-time-login', CreateOneTimeLoginUrlController::class)->name('api.one-time-login.url');
});

// Apidapter authenticates with its own per-tenant key, never the Olympus key.
Route::middleware([
    'throttle:api',
    CheckApidapterKey::class,
])->group(function (): void {
    Route::get('/apidapter/connection', ShowApidapterConnectionController::class)
        ->name('api.apidapter.connection');
});
