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

use App\Actions\ConnectToApidapter;
use App\Exceptions\CouldNotConnectToApidapterException;
use App\Models\Tenant;
use App\Settings\ApidapterSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\freezeTime;

$connectorId = '01a2c7a7-a658-7feb-b252-85e477b6b441';
$code = "/api/connectors/{$connectorId}/connect?expires=1798654024&nonce=a-nonce&signature=a-signature";
$connectUrl = "https://apidapter.test{$code}";

$connect = fn (string $code) => app(ConnectToApidapter::class)($code);

beforeEach(function (): void {
    config(['services.apidapter.url' => 'https://apidapter.test/']);

    Http::preventStrayRequests();
});

it('connects the tenant and keeps only a hash of the key', function () use ($connectorId, $code, $connectUrl, $connect): void {
    freezeTime();

    Http::fake([$connectUrl => Http::response(['apidapter' => ['connector_id' => $connectorId, 'key' => 'the-apidapter-key', 'url' => 'https://apidapter.test']])]);

    expect(app(ApidapterSettings::class)->key_hash)->toBeNull();

    $connect($code);

    $settings = app(ApidapterSettings::class);
    $settings->refresh();

    expect($settings->connector_id)->toBe($connectorId)
        ->and($settings->key_hash)->toBe(ApidapterSettings::hashKey('the-apidapter-key'))
        ->and($settings->isKey('the-apidapter-key'))->toBeTrue()
        ->and($settings->connected_at?->toDateTimeString())->toBe(now()->toDateTimeString());

    Http::assertSent(fn (Request $request): bool => $request->url() === $connectUrl
        && $request->method() === 'POST'
        && $request['url'] === 'https://' . Tenant::current()?->domain);
});

it('accepts a code with surrounding whitespace', function () use ($connectorId, $code, $connectUrl, $connect): void {
    Http::fake([$connectUrl => Http::response(['apidapter' => ['connector_id' => $connectorId, 'key' => 'the-apidapter-key']])]);

    $connect("  {$code}\n");

    $settings = app(ApidapterSettings::class);
    $settings->refresh();

    expect($settings->isKey('the-apidapter-key'))->toBeTrue();
});

it('explains why the tenant could not be connected, and stores nothing', function (Closure $response, string $message) use ($connectorId, $code, $connectUrl, $connect): void {
    Http::fake([$connectUrl => $response($connectorId)]);

    expect(fn () => $connect($code))
        ->toThrow(CouldNotConnectToApidapterException::class, $message);

    expect(app(ApidapterSettings::class)->key_hash)->toBeNull();
})->with([
    'code no longer valid' => [fn () => Http::response(['message' => 'Forbidden'], 403), 'has expired, has already been used'],
    'different tenant' => [fn () => Http::response(['message' => 'Different tenant', 'errors' => ['url' => ['Different tenant']]], 422), 'for a different tenant'],
    'rate limited' => [fn () => Http::response(['message' => 'Too Many Attempts.'], 429), 'Too many attempts'],
    'unreachable' => [fn () => Http::failedConnection(), 'could not be reached'],
    'server error' => [fn () => Http::response('Server error', 500), 'could not connect this tenant'],
    'redirected' => [fn () => Http::response('', 302, ['Location' => 'https://example.com']), 'could not connect this tenant'],
    'no key' => [fn (string $connectorId) => Http::response(['apidapter' => ['connector_id' => $connectorId]]), 'could not connect this tenant'],
    'blank key' => [fn (string $connectorId) => Http::response(['apidapter' => ['connector_id' => $connectorId, 'key' => '']]), 'could not connect this tenant'],
    'another connector' => [fn () => Http::response(['apidapter' => ['connector_id' => '01a2c7a7-0000-7feb-b252-85e477b6b441', 'key' => 'the-apidapter-key']]), 'could not connect this tenant'],
]);

it('refuses anything that is not a connection code without sending a request', function (string $code) use ($connect): void {
    expect(fn () => $connect($code))
        ->toThrow(CouldNotConnectToApidapterException::class, 'not an Apidapter connection code');

    Http::assertNothingSent();
})->with([
    'a full URL' => 'https://evil.example/api/connectors/01a2c7a7-a658-7feb-b252-85e477b6b441/connect?signature=a',
    'a protocol-relative URL' => '//evil.example/api/connectors/01a2c7a7-a658-7feb-b252-85e477b6b441/connect?signature=a',
    'another path' => '/api/organizations?signature=a',
    'a path that climbs' => '/api/connectors/01a2c7a7-a658-7feb-b252-85e477b6b441/connect/../../organizations?signature=a',
    'an at sign' => '/api/connectors/01a2c7a7-a658-7feb-b252-85e477b6b441/connect?signature=a@evil.example',
    'a backslash' => '/api/connectors/01a2c7a7-a658-7feb-b252-85e477b6b441/connect?signature=a\\b',
    'whitespace inside' => '/api/connectors/01a2c7a7-a658-7feb-b252-85e477b6b441/connect?signature=a b',
    'no signature' => '/api/connectors/01a2c7a7-a658-7feb-b252-85e477b6b441/connect?expires=1&nonce=a',
    'not a UUID' => '/api/connectors/lakeside/connect?signature=a',
]);

it('refuses to connect when no Apidapter URL is configured', function () use ($code, $connect): void {
    config(['services.apidapter.url' => null]);

    expect(fn () => $connect($code))
        ->toThrow(CouldNotConnectToApidapterException::class, 'not set up for this instance');

    Http::assertNothingSent();
});
