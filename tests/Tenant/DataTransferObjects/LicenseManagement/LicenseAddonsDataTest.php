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

use App\DataTransferObjects\LicenseManagement\LicenseAddonsData;

describe('enterprise ai', function (): void {
    it('disables `enterpriseAi` when the addon is missing', function (): void {
        expect(LicenseAddonsData::from(['onlineForms' => true])->enterpriseAi)->toBeFalse();
    });

    it('keeps `enterpriseAi` as provided', function (bool $isEnterpriseAiEnabled): void {
        expect(LicenseAddonsData::from(['enterpriseAi' => $isEnterpriseAiEnabled])->enterpriseAi)->toBe($isEnterpriseAiEnabled);
    })->with([
        'disabled' => [false],
        'enabled' => [true],
    ]);
});

describe('unified inbox', function (): void {
    it('disables `unifiedInbox` when the addon is missing', function (): void {
        expect(LicenseAddonsData::from(['onlineForms' => true])->unifiedInbox)->toBeFalse();
    });

    it('keeps `unifiedInbox` as provided', function (bool $isUnifiedInboxEnabled): void {
        expect(LicenseAddonsData::from(['unifiedInbox' => $isUnifiedInboxEnabled])->unifiedInbox)->toBe($isUnifiedInboxEnabled);
    })->with([
        'disabled' => [false],
        'enabled' => [true],
    ]);
});

describe('organization support', function (): void {
    it('disables `organizationSupport` when the addon is missing', function (): void {
        expect(LicenseAddonsData::from(['onlineForms' => true])->organizationSupport)->toBeFalse();
    });

    it('keeps `organizationSupport` as provided', function (bool $isOrganizationSupportEnabled): void {
        expect(LicenseAddonsData::from(['organizationSupport' => $isOrganizationSupportEnabled])->organizationSupport)->toBe($isOrganizationSupportEnabled);
    })->with([
        'disabled' => [false],
        'enabled' => [true],
    ]);
});

describe('student management', function (): void {
    // TODO: Cleanup Task (student-management): remove this test when the default changes to false.
    it('defaults studentManagement to true', function (): void {
        expect((new LicenseAddonsData())->studentManagement)->toBeTrue();
    });
});

describe('prospect management', function (): void {
    it('defaults prospectManagement to false', function (): void {
        expect((new LicenseAddonsData())->prospectManagement)->toBeFalse();
    });
});
