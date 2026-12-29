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

declare(strict_types = 1);

use App\Rector\AddInteractsWithMediaUseTagRector;
use CanyonGBS\Common\Rector\CommonSetList;
use CanyonGBS\Common\Rector\ScopePestTestHelpersRector;
use Rector\CodeQuality\Rector\Empty_\SimplifyEmptyCheckOnEmptyArrayRector;
use Rector\CodeQuality\Rector\FunctionLike\SimplifyUselessVariableRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\Assign\RemoveUnusedVariableAssignRector;
use Rector\DeadCode\Rector\Cast\RecastingRemovalRector;
use Rector\DeadCode\Rector\MethodCall\RemoveNullArgOnNullDefaultParamRector;
use Rector\DeadCode\Rector\PropertyProperty\RemoveNullPropertyInitializationRector;
use Rector\DeadCode\Rector\Ternary\RemoveUselessTernaryRector;
use Rector\DeadCode\Rector\Ternary\TernaryToBooleanOrFalseToBooleanAndRector;
use Rector\DeadCode\Rector\TryCatch\RemoveDeadTryCatchRector;
use Rector\Php80\Rector\Catch_\RemoveUnusedVariableInCatchRector;
use Rector\Php81\Rector\Property\ReadOnlyPropertyRector;

require_once __DIR__ . '/rector-rules/AddInteractsWithMediaUseTagRector.php';

return static function (RectorConfig $rectorConfig): void {
    $rectorConfig->paths([
        __DIR__ . '/tests/*.php',
        __DIR__ . '/tests/Helpers',
        __DIR__ . '/tests/Tenant',
        __DIR__ . '/tests/TenantMigrations',
        __DIR__ . '/app',
        __DIR__ . '/tests/Landlord',
        __DIR__ . '/app-modules',
        __DIR__ . '/database',
        __DIR__ . '/routes',
    ]);

    $rectorConfig->skip([
        __DIR__ . '/app-modules/*/vendor',
        // keep the global helper functions
        ScopePestTestHelpersRector::class => [
            __DIR__ . '/tests/Landlord',
        ],
        // the variable is used by commented out code
        RemoveUnusedVariableAssignRector::class => [
            __DIR__ . '/app/Http/Middleware/AuthGates.php',
        ],
    ]);

    $rectorConfig->sets([
        CommonSetList::COMMON,
    ]);

    $rectorConfig->rule(RemoveUnusedVariableInCatchRector::class);

    $rectorConfig->rule(AddInteractsWithMediaUseTagRector::class);

    $rectorConfig->rule(SimplifyUselessVariableRector::class);

    $rectorConfig->rules([
        RemoveUnusedVariableAssignRector::class,
        RemoveNullArgOnNullDefaultParamRector::class,
        RemoveUselessTernaryRector::class,
        TernaryToBooleanOrFalseToBooleanAndRector::class,
        RemoveDeadTryCatchRector::class,
        RemoveNullPropertyInitializationRector::class,
        RecastingRemovalRector::class,
        SimplifyEmptyCheckOnEmptyArrayRector::class,
        ReadOnlyPropertyRector::class,
    ]);
};
