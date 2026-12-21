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

use AdvisingApp\Ai\Actions\IssueEmployeeAdvisorEmbedTokens;
use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Authorization\Models\Role;
use App\Models\Authenticatable;
use App\Models\SystemUser;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

use function Pest\Laravel\{actingAs, get, withToken};

describe('API documentation authorization', function (): void {
    it('allows super admins to access the API documentation', function (): void {
        $user = User::factory()->create();
        $role = Role::query()->firstOrCreate([
            'name' => Authenticatable::SUPER_ADMIN_ROLE,
            'guard_name' => 'web',
        ]);
        $user->assignRole($role);

        expect(Gate::forUser($user)->allows('viewApiDocs'))->toBeTrue();

        actingAs($user);

        get('/docs/api/v1')
            ->assertSuccessful();

        get('/docs/api/v1.json')->assertSuccessful();
    });

    it('allows partner admins to access the API documentation', function (): void {
        $user = User::factory()->create();
        $role = Role::query()->firstOrCreate([
            'name' => Authenticatable::PARTNER_ADMIN_ROLE,
            'guard_name' => 'web',
        ]);
        $user->assignRole($role);

        expect(Gate::forUser($user)->allows('viewApiDocs'))->toBeTrue();

        actingAs($user);

        get('/docs/api/v1')
            ->assertSuccessful();

        get('/docs/api/v1.json')->assertSuccessful();
    });

    it('denies API documentation access to regular users and guests', function (): void {
        $user = User::factory()->create();

        expect(Gate::forUser($user)->allows('viewApiDocs'))->toBeFalse()
            ->and(Gate::allows('viewApiDocs'))->toBeFalse();

        actingAs($user);

        get('/docs/api/v1')
            ->assertForbidden();

        get('/docs/api/v1.json')->assertForbidden();

        auth()->logout();

        get('/docs/api/v1')
            ->assertForbidden();

        get('/docs/api/v1.json')->assertForbidden();
    });
});

describe('Sanctum token authentication', function (): void {
    it('does not authenticate staff tokens', function (Closure $makeToken): void {
        withToken($makeToken(User::factory()->create()))
            ->getJson(route('api.v1.students.index'))
            ->assertUnauthorized();
    })->with([
        'an Employee Advisor widget access token' => fn (User $user): string => app(IssueEmployeeAdvisorEmbedTokens::class)($user, AiAssistant::factory()->create())['access_token']->plainTextToken,
        'a token with every ability' => fn (User $user): string => $user->createToken('test', ['*'])->plainTextToken,
    ]);

    it('still authenticates system user API tokens', function (): void {
        $systemUser = SystemUser::factory()->create();

        $response = withToken($systemUser->createToken('api', ['api'])->plainTextToken)
            ->getJson(route('api.v1.students.index'));

        expect($response->status())->not->toBe(401);
    });
});
