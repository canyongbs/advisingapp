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

use App\Features\ApidapterConnectionFeature;
use App\Models\Tenant;
use App\Settings\ApidapterSettings;

use function Pest\Laravel\getJson;

$connectTenant = function (?string $key = 'the-apidapter-key'): void {
    $settings = app(ApidapterSettings::class);
    $settings->key_hash = $key === null ? null : ApidapterSettings::hashKey($key);
    $settings->save();
};

beforeEach(function (): void {
    // Until the feature's settings page ships, no migration activates its flag.
    ApidapterConnectionFeature::activate();
});

it('returns the tenant ID and database name to Apidapter', function () use ($connectTenant): void {
    $connectTenant();

    $tenant = Tenant::current();

    getJson(route('api.apidapter.connection', [], false), ['Authorization' => 'Bearer the-apidapter-key'])
        ->assertOk()
        ->assertExactJson([
            'tenant_id' => $tenant?->getKey(),
            'database' => $tenant?->config->database->database,
        ]);
});

it('throttles repeated requests', function () use ($connectTenant): void {
    $connectTenant();

    foreach (range(1, 60) as $attempt) {
        getJson(route('api.apidapter.connection', [], false), ['Authorization' => 'Bearer the-apidapter-key'])
            ->assertOk();
    }

    getJson(route('api.apidapter.connection', [], false), ['Authorization' => 'Bearer the-apidapter-key'])
        ->assertTooManyRequests();
});

describe('authorization', function () use ($connectTenant): void {
    it('rejects a request without the tenant\'s Apidapter key', function (?string $storedKey, array $headers) use ($connectTenant): void {
        $connectTenant($storedKey);

        getJson(route('api.apidapter.connection', [], false), $headers)
            ->assertForbidden()
            ->assertExactJson(['message' => 'Invalid Apidapter key']);
    })->with([
        'no key' => ['the-apidapter-key', []],
        'wrong key' => ['the-apidapter-key', ['Authorization' => 'Bearer another-key']],
        'not connected' => [null, ['Authorization' => 'Bearer the-apidapter-key']],
    ]);

    it('does not exist until the feature is on', function () use ($connectTenant): void {
        $connectTenant();

        ApidapterConnectionFeature::deactivate();

        getJson(route('api.apidapter.connection', [], false), ['Authorization' => 'Bearer the-apidapter-key'])
            ->assertNotFound();
    });
});
