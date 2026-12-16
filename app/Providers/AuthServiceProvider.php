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

use App\Enums\Feature;
use App\Models\Authenticatable;
use App\Models\User;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Guard;
use Spatie\Permission\PermissionRegistrar;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        $this->registerPolicies();

        Gate::before(
            function (Authenticatable $authenticatable, string $ability): ?bool {
                if ($ability === 'viewApiDocs') {
                    return $authenticatable->isSuperAdmin() || $authenticatable->isPartnerAdmin();
                }

                if (! ($authenticatable->isSuperAdmin() || $authenticatable->isPartnerAdmin())) {
                    return null;
                }

                return app(PermissionRegistrar::class)->getPermissions([
                    'name' => $ability,
                    'guard_name' => Guard::getDefaultName($authenticatable),
                ], onlyOne: true)->isNotEmpty() ?: null;
            }
        );

        collect(Feature::cases())
            ->each(fn (Feature $feature) => $feature->generateGate());

        // Staff tokens are only for the embedded Employee Advisor, which checks them itself, so the
        // Sanctum guard (the public API and widget broadcasting) must never accept them.
        Sanctum::authenticateAccessTokensUsing(
            fn (PersonalAccessToken $accessToken, bool $isValid): bool => $isValid && (! $accessToken->tokenable instanceof User),
        );
    }
}
