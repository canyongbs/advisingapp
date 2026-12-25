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

use AdvisingApp\Authorization\Enums\AzureMatchingProperty;
use AdvisingApp\Authorization\Settings\AzureSsoSettings;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withSession;

use SocialiteProviders\Azure\User as AzureUser;

$fakeAzureSocialiteDriver = function (string $email): void {
    $socialiteUser = new AzureUser();
    $socialiteUser->principalName = $email;
    $socialiteUser->mail = $email;
    $socialiteUser->token = 'fake-token';
    $socialiteUser->name = 'External User';
    $socialiteUser->avatar = 'https://example.com/avatar.png';
    $driver = Mockery::mock();
    $driver->shouldReceive('setConfig')->andReturnSelf(); // @phpstan-ignore method.notFound
    $driver->shouldReceive('user')->andReturn($socialiteUser);
    Socialite::shouldReceive('driver')->andReturn($driver);
};

beforeEach(function (): void {
    $settings = app(AzureSsoSettings::class);
    $settings->matching_property = AzureMatchingProperty::UserPrincipalName;
    $settings->save();

    Sleep::fake();
});

it('does not report an error when the user has no Azure profile photo', function () use ($fakeAzureSocialiteDriver): void {
    Exceptions::fake();

    $user = User::factory()->external()->create();

    $fakeAzureSocialiteDriver($user->email);

    Http::fake([
        'graph.microsoft.com/*' => Http::response([
            'error' => [
                'code' => 'ImageNotFound',
                'message' => "Exception of type 'Microsoft.People.Image.Common.Exceptions.ImageNotFoundException' was thrown.",
            ],
        ], 404),
    ]);

    get(route('socialite.callback', ['provider' => 'azure']))
        ->assertRedirect();

    assertAuthenticatedAs($user);

    Http::assertSentCount(1);

    Exceptions::assertNothingReported();

    expect($user->refresh()->getFirstMedia('avatar'))->toBeNull();
});

it('retries and reports transient Azure failures', function (int $status) use ($fakeAzureSocialiteDriver): void {
    Exceptions::fake();

    $user = User::factory()->external()->create();

    $fakeAzureSocialiteDriver($user->email);

    Http::fake([
        'graph.microsoft.com/*' => Http::response('error', $status),
    ]);

    get(route('socialite.callback', ['provider' => 'azure']))
        ->assertRedirect();

    assertAuthenticatedAs($user);

    Http::assertSentCount(3);

    Exceptions::assertReported(RequestException::class);
})->with([
    'server error' => [500],
    'rate limit' => [429],
]);

it('does not report when Azure returns a non-error response that is not successful', function () use ($fakeAzureSocialiteDriver): void {
    Exceptions::fake();

    $user = User::factory()->external()->create();

    $fakeAzureSocialiteDriver($user->email);

    Http::fake([
        'graph.microsoft.com/*' => Http::response('', 302),
    ]);

    get(route('socialite.callback', ['provider' => 'azure']))
        ->assertRedirect();

    assertAuthenticatedAs($user);

    Http::assertSentCount(1);

    Exceptions::assertNothingReported();
});

it('still logs the user in and reports the error when the Azure photo request fails to connect', function () use ($fakeAzureSocialiteDriver): void {
    Exceptions::fake();

    $user = User::factory()->external()->create();

    $fakeAzureSocialiteDriver($user->email);

    Http::fake(fn (): never => throw new ConnectionException('Connection timed out'));

    get(route('socialite.callback', ['provider' => 'azure']))
        ->assertRedirect();

    assertAuthenticatedAs($user);

    Exceptions::assertReported(ConnectionException::class);
});

it('passes the login hint to the provider along with the prompt only when it is a valid email', function (string $loginHint, array $expectedParameters): void {
    $driver = Mockery::mock();
    $driver->shouldReceive('setConfig')->andReturnSelf();
    $driver->shouldReceive('with')->once()->with($expectedParameters)->andReturnSelf();
    $driver->shouldReceive('redirect')->andReturn(redirect('https://login.example.com'));
    Socialite::shouldReceive('driver')->andReturn($driver);

    get(route('socialite.redirect', ['provider' => 'azure', 'login_hint' => $loginHint]))
        ->assertRedirect('https://login.example.com');
})->with([
    'valid email' => ['user@example.com', ['prompt' => 'select_account', 'login_hint' => 'user@example.com']],
    'invalid email' => ['not-an-email', ['prompt' => 'select_account']],
]);

describe('invalid state', function (): void {
    it('sends a signed out user back to login with a message and reports the failure', function (array $session, bool $hadState): void {
        Exceptions::fake();

        withSession($session)
            ->get(route('socialite.callback', ['provider' => 'azure', 'state' => 'returned-state']))
            ->assertRedirect(Filament::getLoginUrl());

        Notification::assertNotified('Sign-in could not be completed. Please try again.');

        Exceptions::assertReported(InvalidStateException::class);

        expect(Context::get('socialite_session_had_state'))->toBe($hadState);
    })->with([
        'no state in the session' => [[], false],
        'different state in the session' => [['state' => 'other-state'], true],
    ]);

    it('sends a signed in user to the dashboard without a message', function (): void {
        Exceptions::fake();

        $user = User::factory()->external()->create();

        actingAs($user)
            ->get(route('socialite.callback', ['provider' => 'azure', 'state' => 'returned-state']))
            ->assertRedirect(Filament::getUrl());

        Notification::assertNotNotified();

        assertAuthenticatedAs($user);
    });
});
