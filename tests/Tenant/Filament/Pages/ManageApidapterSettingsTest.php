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
use App\Filament\Pages\ManageApidapterSettings;
use App\Settings\ApidapterSettings;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Tests\asSuperAdmin;

$connectorId = '01a2c7a7-a658-7feb-b252-85e477b6b441';
$code = "/api/connectors/{$connectorId}/connect?expires=1798654024&nonce=a-nonce&signature=a-signature";

$connectTenant = function () use ($connectorId): void {
    $settings = app(ApidapterSettings::class);
    $settings->connector_id = $connectorId;
    $settings->key_hash = ApidapterSettings::hashKey('the-apidapter-key');
    $settings->connected_at = CarbonImmutable::parse('2026-12-30 15:00:00');
    $settings->save();
};

beforeEach(function (): void {
    config(['services.apidapter.url' => 'https://apidapter.test']);

    Http::preventStrayRequests();

    asSuperAdmin();
});

it('can render the page', function (): void {
    get(ManageApidapterSettings::getUrl())
        ->assertSuccessful();
});

it('connects the tenant with a connection code', function () use ($connectorId, $code): void {
    Http::fake(["https://apidapter.test{$code}" => Http::response(['apidapter' => ['connector_id' => $connectorId, 'key' => 'the-apidapter-key']])]);

    Livewire::test(ManageApidapterSettings::class)
        ->fillForm(['code' => $code])
        ->call('connect')
        ->assertHasNoFormErrors()
        ->assertNotified('Connected to Apidapter')
        ->assertRedirect(ManageApidapterSettings::getUrl());

    $settings = app(ApidapterSettings::class);
    $settings->refresh();

    expect($settings->isKey('the-apidapter-key'))->toBeTrue();
});

it('shows why the tenant could not be connected', function () use ($code): void {
    Http::fake(["https://apidapter.test{$code}" => Http::response(['message' => 'Forbidden'], 403)]);

    Livewire::test(ManageApidapterSettings::class)
        ->fillForm(['code' => $code])
        ->call('connect')
        ->assertNotified('Could not connect to Apidapter')
        ->assertFormSet(['code' => $code]);

    expect(app(ApidapterSettings::class)->isConnected())->toBeFalse();
});

it('validates the inputs', function (mixed $value, string $rule): void {
    Livewire::test(ManageApidapterSettings::class)
        ->fillForm(['code' => $value])
        ->call('connect')
        ->assertHasFormErrors(['code' => $rule]);

    Http::assertNothingSent();
})->with([
    'code required' => [null, 'required'],
    'code max' => fn (): array => [str_repeat('a', 2049), 'max'],
]);

it('shows when the tenant connected', function () use ($connectTenant, $connectorId): void {
    $connectTenant();

    Livewire::test(ManageApidapterSettings::class)
        ->assertSchemaStateSet([
            'connection.connected_at' => CarbonImmutable::parse('2026-12-30 15:00:00'),
            'connection.connector_id' => $connectorId,
        ], 'content');
});

it('disconnects the tenant, so its key stops working', function () use ($connectTenant): void {
    $connectTenant();

    Livewire::test(ManageApidapterSettings::class)
        ->callAction(TestAction::make('disconnect')->schemaComponent('connection.connectionActions', schema: 'content'))
        ->assertNotified('Disconnected from Apidapter')
        ->assertRedirect(ManageApidapterSettings::getUrl());

    $settings = app(ApidapterSettings::class);
    $settings->refresh();

    expect($settings->isConnected())->toBeFalse()
        ->and($settings->connector_id)->toBeNull()
        ->and($settings->connected_at)->toBeNull();

    getJson(route('api.apidapter.connection', [], false), ['Authorization' => 'Bearer the-apidapter-key'])
        ->assertForbidden();
});

describe('authorization', function (): void {
    it('denies access to someone who is not a super admin', function (): void {
        actingAs(user());

        get(ManageApidapterSettings::getUrl())
            ->assertForbidden();
    });

    it('denies access while the feature is off', function (): void {
        ApidapterConnectionFeature::deactivate();

        get(ManageApidapterSettings::getUrl())
            ->assertForbidden();
    });
});
