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

use AdvisingApp\Authorization\Enums\LicenseType;
use App\Models\Authenticatable;
use App\Models\User;
use App\Settings\LicenseSettings;

use function PHPUnit\Framework\assertEquals;
use function Tests\setProspectManagementEnabled;
use function Tests\setStudentManagementEnabled;

test('Users are counted in the available seats', function (LicenseType $licenseType): void {
    $licenseSettings = app(LicenseSettings::class);

    $totalSeats = rand(1, 200);

    $licenseSettings->data->limits->conversationalAiSeats = $totalSeats;
    $licenseSettings->data->limits->retentionCrmSeats = $totalSeats;
    $licenseSettings->data->limits->recruitmentCrmSeats = $totalSeats;

    $licenseSettings->save();

    $superAdmin = User::factory()->create();

    $superAdmin->grantLicense($licenseType);

    assertEquals(1, $licenseType->getSeatsInUse());
    assertEquals($totalSeats - 1, $licenseType->getAvailableSeats());
})
    ->with([
        LicenseType::ConversationalAi,
        LicenseType::RetentionCrm,
        LicenseType::RecruitmentCrm,
    ]);

test('Users with a Super Admin role are not counted in the available seats', function (LicenseType $licenseType): void {
    $licenseSettings = app(LicenseSettings::class);

    $totalSeats = rand(1, 200);

    $licenseSettings->data->limits->conversationalAiSeats = $totalSeats;
    $licenseSettings->data->limits->retentionCrmSeats = $totalSeats;
    $licenseSettings->data->limits->recruitmentCrmSeats = $totalSeats;

    $licenseSettings->save();

    $superAdmin = User::factory()->create();
    $superAdmin->assignRole(Authenticatable::SUPER_ADMIN_ROLE);

    $superAdmin->grantLicense($licenseType);

    assertEquals(0, $licenseType->getSeatsInUse());
    assertEquals($totalSeats, $licenseType->getAvailableSeats());
})
    ->with([
        LicenseType::ConversationalAi,
        LicenseType::RetentionCrm,
        LicenseType::RecruitmentCrm,
    ]);

it('treats the `ConversationalAi` license type as having no seats while Enterprise AI is disabled', function (): void {
    $licenseSettings = app(LicenseSettings::class);
    $licenseSettings->data->limits->conversationalAiSeats = 10;
    $licenseSettings->save();

    expect(LicenseType::ConversationalAi->isEnabled())->toBeTrue()
        ->and(LicenseType::ConversationalAi->getSeats())->toBe(10)
        ->and(LicenseType::ConversationalAi->isLicensable())->toBeTrue()
        ->and(LicenseType::ConversationalAi->hasAvailableLicenses())->toBeTrue();

    $licenseSettings->data->addons->enterpriseAi = false;
    $licenseSettings->save();

    expect(LicenseType::ConversationalAi->isEnabled())->toBeFalse()
        ->and(LicenseType::ConversationalAi->getSeats())->toBe(0)
        ->and(LicenseType::ConversationalAi->isLicensable())->toBeFalse()
        ->and(LicenseType::ConversationalAi->hasAvailableLicenses())->toBeFalse();
});

it('excludes the `ConversationalAi` license type from the enabled cases while Enterprise AI is disabled', function (): void {
    expect(LicenseType::enabledCases())->toBe(LicenseType::cases());

    $licenseSettings = app(LicenseSettings::class);
    $licenseSettings->data->addons->enterpriseAi = false;
    $licenseSettings->save();

    expect(LicenseType::enabledCases())->toBe([LicenseType::RetentionCrm, LicenseType::RecruitmentCrm]);
});

it('does not disable CRM license types while Enterprise AI is disabled', function (LicenseType $licenseType): void {
    $licenseSettings = app(LicenseSettings::class);
    $licenseSettings->data->limits->retentionCrmSeats = 10;
    $licenseSettings->data->limits->recruitmentCrmSeats = 10;
    $licenseSettings->data->addons->enterpriseAi = false;
    $licenseSettings->save();

    expect($licenseType->isEnabled())->toBeTrue()
        ->and($licenseType->getSeats())->toBe(10)
        ->and($licenseType->isLicensable())->toBeTrue();
})
    ->with([
        LicenseType::RetentionCrm,
        LicenseType::RecruitmentCrm,
    ]);

describe('student management', function (): void {
    it('treats the `RetentionCrm` license type as having no seats while disabled', function (): void {
        $licenseSettings = app(LicenseSettings::class);
        $licenseSettings->data->limits->retentionCrmSeats = 10;
        $licenseSettings->save();

        expect(LicenseType::RetentionCrm->isEnabled())->toBeTrue()
            ->and(LicenseType::RetentionCrm->getSeats())->toBe(10);

        setStudentManagementEnabled(false);

        expect(LicenseType::RetentionCrm->isEnabled())->toBeFalse()
            ->and(LicenseType::RetentionCrm->getSeats())->toBe(0)
            ->and(LicenseType::RetentionCrm->isLicensable())->toBeFalse();

        setStudentManagementEnabled(true);

        expect(LicenseType::RetentionCrm->getSeats())->toBe(10);
    });

    it('excludes `RetentionCrm` from the enabled cases while disabled', function (): void {
        setStudentManagementEnabled(false);

        expect(LicenseType::enabledCases())->toBe([LicenseType::ConversationalAi, LicenseType::RecruitmentCrm]);

        setStudentManagementEnabled(true);

        expect(LicenseType::enabledCases())->toBe(LicenseType::cases());
    });

    it('does not let users hold a Retention license while disabled', function (): void {
        $user = User::factory()->licensed(LicenseType::RetentionCrm)->create();

        expect($user->hasLicense(LicenseType::RetentionCrm))->toBeTrue()
            ->and($user->hasAnyLicense(LicenseType::RetentionCrm))->toBeTrue();

        setStudentManagementEnabled(false);

        expect($user->hasLicense(LicenseType::RetentionCrm))->toBeFalse()
            ->and($user->hasAnyLicense(LicenseType::RetentionCrm))->toBeFalse();

        setStudentManagementEnabled(true);

        expect($user->hasLicense(LicenseType::RetentionCrm))->toBeTrue();
    });

    it('keeps the `RecruitmentCrm` license type enabled while Student Management is disabled', function (): void {
        setStudentManagementEnabled(false);

        expect(LicenseType::RecruitmentCrm->isEnabled())->toBeTrue();
    });
});

describe('prospect management', function (): void {
    it('treats the `RecruitmentCrm` license type as having no seats while disabled', function (): void {
        $licenseSettings = app(LicenseSettings::class);
        $licenseSettings->data->limits->recruitmentCrmSeats = 10;
        $licenseSettings->save();

        expect(LicenseType::RecruitmentCrm->isEnabled())->toBeTrue()
            ->and(LicenseType::RecruitmentCrm->getSeats())->toBe(10);

        setProspectManagementEnabled(false);

        expect(LicenseType::RecruitmentCrm->isEnabled())->toBeFalse()
            ->and(LicenseType::RecruitmentCrm->getSeats())->toBe(0)
            ->and(LicenseType::RecruitmentCrm->isLicensable())->toBeFalse();

        setProspectManagementEnabled(true);

        expect(LicenseType::RecruitmentCrm->getSeats())->toBe(10);
    });

    it('excludes `RecruitmentCrm` from the enabled cases while disabled', function (): void {
        setProspectManagementEnabled(false);

        expect(LicenseType::enabledCases())->toBe([LicenseType::ConversationalAi, LicenseType::RetentionCrm]);

        setProspectManagementEnabled(true);

        expect(LicenseType::enabledCases())->toBe(LicenseType::cases());
    });

    it('does not disable the other license types', function (): void {
        setProspectManagementEnabled(false);

        expect(LicenseType::RetentionCrm->isEnabled())->toBeTrue()
            ->and(LicenseType::ConversationalAi->isEnabled())->toBeTrue();
    });

    it('does not let users hold a Recruitment license while disabled', function (): void {
        $user = User::factory()->licensed(LicenseType::RecruitmentCrm)->create();

        expect($user->hasLicense(LicenseType::RecruitmentCrm))->toBeTrue();

        setProspectManagementEnabled(false);

        expect($user->hasLicense(LicenseType::RecruitmentCrm))->toBeFalse()
            ->and($user->hasAnyLicense([LicenseType::RetentionCrm, LicenseType::RecruitmentCrm]))->toBeFalse();

        setProspectManagementEnabled(true);

        expect($user->hasLicense(LicenseType::RecruitmentCrm))->toBeTrue();
    });
});
