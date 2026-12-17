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

/**
 * @param array<string, mixed> $limits
 * @param array<string, mixed> $addons
 *
 * @return array<string, mixed>
 */
$licenseDataPayload = function (bool $snake, array $limits, array $addons): array {
    return [
        $snake ? 'updated_at' : 'updatedAt' => now()->toIso8601String(),
        'subscription' => [
            $snake ? 'client_name' : 'clientName' => null,
            $snake ? 'partner_name' : 'partnerName' => null,
            $snake ? 'start_date' : 'startDate' => null,
            $snake ? 'end_date' : 'endDate' => null,
        ],
        'limits' => $limits,
        'addons' => $addons,
    ];
};

it('resolves studentManagement from retention seats when the key is missing', function (bool $snake, ?int $seats, bool $expected) use ($licenseDataPayload): void {
    $limits = $seats === null ? [] : [$snake ? 'retention_crm_seats' : 'retentionCrmSeats' => $seats];
    $addons = [$snake ? 'online_forms' : 'onlineForms' => true];

    expect(LicenseData::from($licenseDataPayload($snake, $limits, $addons))->addons->studentManagement)->toBe($expected);
})->with([
    'camel, 0 seats' => [false, 0, false],
    'camel, 5 seats' => [false, 5, true],
    'snake, 0 seats' => [true, 0, false],
    'snake, 5 seats' => [true, 5, true],
    'no seats' => [false, null, false],
]);

it('keeps studentManagement as provided', function (bool $snake, bool $provided, int $seats) use ($licenseDataPayload): void {
    $limits = [$snake ? 'retention_crm_seats' : 'retentionCrmSeats' => $seats];
    $addons = [$snake ? 'student_management' : 'studentManagement' => $provided];

    expect(LicenseData::from($licenseDataPayload($snake, $limits, $addons))->addons->studentManagement)->toBe($provided);
})->with([
    'camel false, 5 seats' => [false, false, 5],
    'camel true, 0 seats' => [false, true, 0],
    'snake false, 5 seats' => [true, false, 5],
    'snake true, 0 seats' => [true, true, 0],
]);

it('resolves prospectManagement from recruitment seats when the key is missing', function (bool $snake, ?int $seats, bool $expected) use ($licenseDataPayload): void {
    $limits = $seats === null ? [] : [$snake ? 'recruitment_crm_seats' : 'recruitmentCrmSeats' => $seats];
    $addons = [$snake ? 'online_forms' : 'onlineForms' => true];

    expect(LicenseData::from($licenseDataPayload($snake, $limits, $addons))->addons->prospectManagement)->toBe($expected);
})->with([
    'camel, 0 seats' => [false, 0, false],
    'camel, 5 seats' => [false, 5, true],
    'snake, 0 seats' => [true, 0, false],
    'snake, 5 seats' => [true, 5, true],
    'no seats' => [false, null, false],
]);

it('keeps prospectManagement as provided', function (bool $snake, bool $provided, int $seats) use ($licenseDataPayload): void {
    $limits = [$snake ? 'recruitment_crm_seats' : 'recruitmentCrmSeats' => $seats];
    $addons = [$snake ? 'prospect_management' : 'prospectManagement' => $provided];

    expect(LicenseData::from($licenseDataPayload($snake, $limits, $addons))->addons->prospectManagement)->toBe($provided);
})->with([
    'camel false, 5 seats' => [false, false, 5],
    'camel true, 0 seats' => [false, true, 0],
    'snake false, 5 seats' => [true, false, 5],
    'snake true, 0 seats' => [true, true, 0],
]);

it('resolves each addon independently', function (bool $snake, array $limits, array $addons, bool $expectedStudent, bool $expectedProspect) use ($licenseDataPayload): void {
    $license = LicenseData::from($licenseDataPayload($snake, $limits, $addons));

    expect($license->addons->studentManagement)->toBe($expectedStudent)
        ->and($license->addons->prospectManagement)->toBe($expectedProspect);
})->with([
    'student present, prospect missing' => [false, ['recruitmentCrmSeats' => 5], ['studentManagement' => false], false, true],
    'prospect present, student missing' => [false, ['retentionCrmSeats' => 5], ['prospectManagement' => false], true, false],
    'both missing' => [false, ['retentionCrmSeats' => 0, 'recruitmentCrmSeats' => 5], [], false, true],
    'snake student present, prospect missing' => [true, ['retention_crm_seats' => 5, 'recruitment_crm_seats' => 5], ['student_management' => false], false, true],
    'snake student present, no recruitment seats' => [true, ['retention_crm_seats' => 5, 'recruitment_crm_seats' => 0], ['student_management' => true], true, false],
]);

it('leaves an existing LicenseData instance unchanged', function () use ($licenseDataPayload): void {
    $license = LicenseData::from($licenseDataPayload(false, ['retentionCrmSeats' => 5, 'recruitmentCrmSeats' => 5], ['studentManagement' => false, 'prospectManagement' => false]));

    expect(LicenseData::from($license)->addons->studentManagement)->toBeFalse()
        ->and(LicenseData::from($license)->addons->prospectManagement)->toBeFalse();
});
