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

use App\DataTransferObjects\LicenseManagement\LicenseData;
use App\Http\Controllers\Tenants\CreateTenantController;
use App\Http\Requests\Tenants\CreateTenantRequest;
use App\Models\Tenant;
use App\Multitenancy\Actions\CreateTenant;
use App\Multitenancy\DataTransferObjects\TenantConfig;
use Illuminate\Validation\ValidationException;

/**
 * @param array<string, mixed> $addons
 * @param list<string> $omittedAddons
 * @param array<string, mixed> $limits
 */
$createTenantControllerRequest = function (array $addons = [], array $omittedAddons = [], array $limits = []): CreateTenantRequest {
    $request = CreateTenantRequest::create('/', 'POST', [
        'domain' => 'create-tenant-controller-test.example.com',
        'database' => 'create_tenant_controller_test',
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
            'clientName' => 'Client',
            'partnerName' => 'Partner',
            'startDate' => now()->subYear()->toIso8601String(),
            'endDate' => now()->addYear()->toIso8601String(),
        ],
    ]);
    $request->setContainer(app());
    $request->setRedirector(app('redirect'));
    $request->validateResolved();

    return $request;
};

it('passes the `studentManagement` addon through as provided', function (array $addons, bool $expected) use ($createTenantControllerRequest): void {
    $capturedLicenseData = null;

    $createTenant = Mockery::mock(CreateTenant::class);
    $createTenant
        ->shouldReceive('__invoke')
        ->once()
        ->andReturnUsing(function (string $name, string $domain, TenantConfig $config, ?LicenseData $licenseData = null) use (&$capturedLicenseData): Tenant {
            $capturedLicenseData = $licenseData;

            return Tenant::query()->firstOrFail();
        });
    app()->instance(CreateTenant::class, $createTenant);

    $response = app(CreateTenantController::class)(
        $createTenantControllerRequest($addons),
    );

    expect($response->getStatusCode())->toBe(200)
        ->and($capturedLicenseData)->toBeInstanceOf(LicenseData::class)
        ->and($capturedLicenseData?->addons->studentManagement)->toBe($expected);
})->with([
    'explicitly disabled' => [['studentManagement' => false], false],
    'explicitly enabled' => [['studentManagement' => true], true],
]);

it('rejects a missing `studentManagement` addon', function () use ($createTenantControllerRequest): void {
    $thrownException = null;

    try {
        $createTenantControllerRequest(omittedAddons: ['studentManagement']);
    } catch (ValidationException $exception) {
        $thrownException = $exception;
    }

    expect($thrownException)->toBeInstanceOf(ValidationException::class)
        ->and($thrownException?->errors())->toHaveKey('addons.studentManagement');
});

it('rejects a non-boolean `studentManagement` addon', function () use ($createTenantControllerRequest): void {
    $thrownException = null;

    try {
        $createTenantControllerRequest(['studentManagement' => 'x']);
    } catch (ValidationException $exception) {
        $thrownException = $exception;
    }

    expect($thrownException)->toBeInstanceOf(ValidationException::class)
        ->and($thrownException?->errors())->toHaveKey('addons.studentManagement');
});

it('passes the `prospectManagement` addon through as provided', function (array $addons, bool $expected) use ($createTenantControllerRequest): void {
    $capturedLicenseData = null;

    $createTenant = Mockery::mock(CreateTenant::class);
    $createTenant
        ->shouldReceive('__invoke')
        ->once()
        ->andReturnUsing(function (string $name, string $domain, TenantConfig $config, ?LicenseData $licenseData = null) use (&$capturedLicenseData): Tenant {
            $capturedLicenseData = $licenseData;

            return Tenant::query()->firstOrFail();
        });
    app()->instance(CreateTenant::class, $createTenant);

    $response = app(CreateTenantController::class)(
        $createTenantControllerRequest($addons),
    );

    expect($response->getStatusCode())->toBe(200)
        ->and($capturedLicenseData)->toBeInstanceOf(LicenseData::class)
        ->and($capturedLicenseData?->addons->prospectManagement)->toBe($expected);
})->with([
    'explicitly disabled' => [['prospectManagement' => false], false],
    'explicitly enabled' => [['prospectManagement' => true], true],
]);

it('rejects a missing `prospectManagement` addon', function () use ($createTenantControllerRequest): void {
    $thrownException = null;

    try {
        $createTenantControllerRequest(omittedAddons: ['prospectManagement']);
    } catch (ValidationException $exception) {
        $thrownException = $exception;
    }

    expect($thrownException)->toBeInstanceOf(ValidationException::class)
        ->and($thrownException?->errors())->toHaveKey('addons.prospectManagement');
});

it('rejects a non-boolean `prospectManagement` addon', function () use ($createTenantControllerRequest): void {
    $thrownException = null;

    try {
        $createTenantControllerRequest(['prospectManagement' => 'x']);
    } catch (ValidationException $exception) {
        $thrownException = $exception;
    }

    expect($thrownException)->toBeInstanceOf(ValidationException::class)
        ->and($thrownException?->errors())->toHaveKey('addons.prospectManagement');
});
