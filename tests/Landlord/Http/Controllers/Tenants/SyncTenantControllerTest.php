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

use AdvisingApp\Ai\Actions\SyncTenantSmartPrompts;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Tenants\SyncTenantController;
use App\Http\Requests\Tenants\SyncTenantRequest;
use App\Jobs\UpdateTenantLicenseData;
use App\Models\Tenant;
use App\Settings\TenantExpirationSettings;
use Illuminate\Support\Facades\Bus;
use Illuminate\Validation\ValidationException;

/**
 * @param array<string, mixed> $addons
 * @param list<string> $omittedAddons
 * @param array<string, mixed> $limits
 */
$syncTenantControllerRequest = function (array $addons = [], array $omittedAddons = [], array $limits = []): SyncTenantRequest {
    $request = SyncTenantRequest::create('/', 'POST', [
        'limits' => array_merge([
            'conversationalAiSeats' => 1,
            'retentionCrmSeats' => 1,
            'recruitmentCrmSeats' => 1,
            'emails' => 1,
            'sms' => 1,
            'resetDate' => '01-01',
            'employeeAdvisorsCount' => 1,
            'customerAdvisorsCount' => 1,
        ], $limits),
        'addons' => array_diff_key(array_merge([
            'employeeAdvisors' => false,
            'customerAdvisors' => false,
            'onlineForms' => false,
            'onlineSurveys' => false,
            'onlineAdmissions' => false,
            'resourceHub' => false,
            'supportPrograms' => false,
            'eventManagement' => false,
            'scheduleAndAppointments' => false,
            'earlyAlert' => false,
            'publicProfiles' => false,
            'enterpriseAi' => false,
            'unifiedInbox' => false,
            'organizationSupport' => false,
            'studentManagement' => false,
            'prospectManagement' => false,
        ], $addons), array_flip($omittedAddons)),
        'subscription' => [
            'clientName' => 'Updated Client',
            'partnerName' => 'Updated Partner',
            'startDate' => now()->subYear()->toIso8601String(),
            'endDate' => now()->addYear()->toIso8601String(),
        ],
        'subscriptionStatus' => SubscriptionStatus::Expired->value,
        'expirationBannerText' => 'Updated expiration banner.',
    ]);
    $request->setContainer(app());
    $request->setRedirector(app('redirect'));
    $request->validateResolved();

    return $request;
};

it('does not persist other sync changes when smart prompt validation fails', function () use ($syncTenantControllerRequest): void {
    Bus::fake();

    $tenant = Tenant::query()->firstOrFail();
    $tenant->subscription_status = SubscriptionStatus::Active;
    $tenant->save();

    $originalBannerText = app(TenantExpirationSettings::class)->period_2_banner_text;

    $syncTenantSmartPrompts = Mockery::mock(SyncTenantSmartPrompts::class);
    $syncTenantSmartPrompts
        ->shouldReceive('execute')
        ->once()
        ->andThrow(ValidationException::withMessages([
            'smartPrompts.0.smart_prompts.0.title' => 'The smart prompt title conflicts with an existing custom prompt.',
        ]));
    assert($syncTenantSmartPrompts instanceof SyncTenantSmartPrompts);

    expect(fn () => app(SyncTenantController::class)(
        $syncTenantControllerRequest(),
        $tenant,
        $syncTenantSmartPrompts,
    ))->toThrow(ValidationException::class);

    Bus::assertNotDispatched(UpdateTenantLicenseData::class);

    expect($tenant->refresh()->subscription_status)->toBe(SubscriptionStatus::Active)
        ->and(app(TenantExpirationSettings::class)->period_2_banner_text)->toBe($originalBannerText);
});

describe('enterprise ai', function () use ($syncTenantControllerRequest): void {
    it('passes the `enterpriseAi` addon through to the tenant license data', function (array $addons, bool $isEnterpriseAiEnabled) use ($syncTenantControllerRequest): void {
        Bus::fake();

        $tenant = Tenant::query()->firstOrFail();

        $syncTenantSmartPrompts = Mockery::mock(SyncTenantSmartPrompts::class);
        $syncTenantSmartPrompts
            ->shouldReceive('execute')
            ->once()
            ->andReturn(fn (): null => null);
        assert($syncTenantSmartPrompts instanceof SyncTenantSmartPrompts);

        $response = app(SyncTenantController::class)(
            $syncTenantControllerRequest($addons),
            $tenant,
            $syncTenantSmartPrompts,
        );

        expect($response->getStatusCode())->toBe(200);

        Bus::assertDispatchedSync(
            UpdateTenantLicenseData::class,
            fn (UpdateTenantLicenseData $job): bool => $job->data->addons->enterpriseAi === $isEnterpriseAiEnabled,
        );
    })->with([
        'explicitly disabled' => [['enterpriseAi' => false], false],
        'explicitly enabled' => [['enterpriseAi' => true], true],
    ]);

    it('rejects a null `enterpriseAi` addon', function () use ($syncTenantControllerRequest): void {
        $thrownException = null;

        try {
            $syncTenantControllerRequest(['enterpriseAi' => null]);
        } catch (ValidationException $exception) {
            $thrownException = $exception;
        }

        expect($thrownException)->toBeInstanceOf(ValidationException::class)
            ->and($thrownException?->errors())->toHaveKey('addons.enterpriseAi');
    });

    it('rejects a missing `enterpriseAi` addon', function () use ($syncTenantControllerRequest): void {
        $thrownException = null;

        try {
            $syncTenantControllerRequest(omittedAddons: ['enterpriseAi']);
        } catch (ValidationException $exception) {
            $thrownException = $exception;
        }

        expect($thrownException)->toBeInstanceOf(ValidationException::class)
            ->and($thrownException?->errors())->toHaveKey('addons.enterpriseAi');
    });
});

describe('student management', function () use ($syncTenantControllerRequest): void {
    it('passes the `studentManagement` addon through to the tenant license data', function (array $addons, bool $expected) use ($syncTenantControllerRequest): void {
        Bus::fake();

        $tenant = Tenant::query()->firstOrFail();

        $syncTenantSmartPrompts = Mockery::mock(SyncTenantSmartPrompts::class);
        $syncTenantSmartPrompts
            ->shouldReceive('execute')
            ->once()
            ->andReturn(fn (): null => null);
        assert($syncTenantSmartPrompts instanceof SyncTenantSmartPrompts);

        $response = app(SyncTenantController::class)(
            $syncTenantControllerRequest($addons),
            $tenant,
            $syncTenantSmartPrompts,
        );

        expect($response->getStatusCode())->toBe(200);

        Bus::assertDispatchedSync(
            UpdateTenantLicenseData::class,
            fn (UpdateTenantLicenseData $job): bool => $job->data->addons->studentManagement === $expected,
        );
    })->with([
        'explicitly disabled' => [['studentManagement' => false], false],
        'explicitly enabled' => [['studentManagement' => true], true],
    ]);

    it('rejects a missing `studentManagement` addon', function () use ($syncTenantControllerRequest): void {
        $thrownException = null;

        try {
            $syncTenantControllerRequest(omittedAddons: ['studentManagement']);
        } catch (ValidationException $exception) {
            $thrownException = $exception;
        }

        expect($thrownException)->toBeInstanceOf(ValidationException::class)
            ->and($thrownException?->errors())->toHaveKey('addons.studentManagement');
    });

    it('rejects an invalid `studentManagement` addon', function (mixed $value) use ($syncTenantControllerRequest): void {
        $thrownException = null;

        try {
            $syncTenantControllerRequest(['studentManagement' => $value]);
        } catch (ValidationException $exception) {
            $thrownException = $exception;
        }

        expect($thrownException)->toBeInstanceOf(ValidationException::class)
            ->and($thrownException?->errors())->toHaveKey('addons.studentManagement');
    })->with([
        'not a boolean' => ['x'],
        'null' => [null],
    ]);
});

describe('unified inbox', function () use ($syncTenantControllerRequest): void {
    it('passes the `unifiedInbox` addon through to the tenant license data', function (bool $isUnifiedInboxEnabled) use ($syncTenantControllerRequest): void {
        Bus::fake();

        $tenant = Tenant::query()->firstOrFail();

        $syncTenantSmartPrompts = Mockery::mock(SyncTenantSmartPrompts::class);
        $syncTenantSmartPrompts
            ->shouldReceive('execute')
            ->once()
            ->andReturn(fn (): null => null);
        assert($syncTenantSmartPrompts instanceof SyncTenantSmartPrompts);

        $response = app(SyncTenantController::class)(
            $syncTenantControllerRequest(['unifiedInbox' => $isUnifiedInboxEnabled]),
            $tenant,
            $syncTenantSmartPrompts,
        );

        expect($response->getStatusCode())->toBe(200);

        Bus::assertDispatchedSync(
            UpdateTenantLicenseData::class,
            fn (UpdateTenantLicenseData $job): bool => $job->data->addons->unifiedInbox === $isUnifiedInboxEnabled,
        );
    })->with([
        'disabled' => [false],
        'enabled' => [true],
    ]);

    it('rejects a null `unifiedInbox` addon', function () use ($syncTenantControllerRequest): void {
        $thrownException = null;

        try {
            $syncTenantControllerRequest(['unifiedInbox' => null]);
        } catch (ValidationException $exception) {
            $thrownException = $exception;
        }

        expect($thrownException)->toBeInstanceOf(ValidationException::class)
            ->and($thrownException?->errors())->toHaveKey('addons.unifiedInbox');
    });

    it('rejects a missing `unifiedInbox` addon', function () use ($syncTenantControllerRequest): void {
        $thrownException = null;

        try {
            $syncTenantControllerRequest(omittedAddons: ['unifiedInbox']);
        } catch (ValidationException $exception) {
            $thrownException = $exception;
        }

        expect($thrownException)->toBeInstanceOf(ValidationException::class)
            ->and($thrownException?->errors())->toHaveKey('addons.unifiedInbox');
    });
});

describe('organization support addon', function () use ($syncTenantControllerRequest): void {
    it('rejects a missing `organizationSupport` addon', function () use ($syncTenantControllerRequest): void {
        $thrownException = null;

        try {
            $syncTenantControllerRequest(omittedAddons: ['organizationSupport']);
        } catch (ValidationException $exception) {
            $thrownException = $exception;
        }

        expect($thrownException)->toBeInstanceOf(ValidationException::class)
            ->and($thrownException?->errors())->toHaveKey('addons.organizationSupport');
    });
});

describe('prospect management', function () use ($syncTenantControllerRequest): void {
    it('passes the `prospectManagement` addon through to the tenant license data', function (array $addons, bool $expected) use ($syncTenantControllerRequest): void {
        Bus::fake();

        $tenant = Tenant::query()->firstOrFail();

        $syncTenantSmartPrompts = Mockery::mock(SyncTenantSmartPrompts::class);
        $syncTenantSmartPrompts
            ->shouldReceive('execute')
            ->once()
            ->andReturn(fn (): null => null);
        assert($syncTenantSmartPrompts instanceof SyncTenantSmartPrompts);

        $response = app(SyncTenantController::class)(
            $syncTenantControllerRequest($addons),
            $tenant,
            $syncTenantSmartPrompts,
        );

        expect($response->getStatusCode())->toBe(200);

        Bus::assertDispatchedSync(
            UpdateTenantLicenseData::class,
            fn (UpdateTenantLicenseData $job): bool => $job->data->addons->prospectManagement === $expected,
        );
    })->with([
        'explicitly disabled' => [['prospectManagement' => false], false],
        'explicitly enabled' => [['prospectManagement' => true], true],
    ]);

    it('rejects a missing `prospectManagement` addon', function () use ($syncTenantControllerRequest): void {
        $thrownException = null;

        try {
            $syncTenantControllerRequest(omittedAddons: ['prospectManagement']);
        } catch (ValidationException $exception) {
            $thrownException = $exception;
        }

        expect($thrownException)->toBeInstanceOf(ValidationException::class)
            ->and($thrownException?->errors())->toHaveKey('addons.prospectManagement');
    });

    it('rejects an invalid `prospectManagement` addon', function (mixed $value) use ($syncTenantControllerRequest): void {
        $thrownException = null;

        try {
            $syncTenantControllerRequest(['prospectManagement' => $value]);
        } catch (ValidationException $exception) {
            $thrownException = $exception;
        }

        expect($thrownException)->toBeInstanceOf(ValidationException::class)
            ->and($thrownException?->errors())->toHaveKey('addons.prospectManagement');
    })->with([
        'not a boolean' => ['x'],
        'null' => [null],
    ]);
});
