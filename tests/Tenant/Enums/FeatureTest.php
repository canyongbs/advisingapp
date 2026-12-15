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

use AdvisingApp\Group\Importers\ProspectGroupSubjectImporter;
use AdvisingApp\Organization\Filament\Exports\OrganizationExporter;
use AdvisingApp\Organization\Filament\Imports\OrganizationImporter;
use AdvisingApp\Prospect\Imports\ProspectImporter;
use AdvisingApp\Report\Filament\Exports\MostRecentProspectsExporter;
use AdvisingApp\Report\Filament\Exports\ProspectExporter;
use App\Enums\Feature;
use Illuminate\Support\Facades\Gate;

use function Tests\setEnterpriseAiEnabled;
use function Tests\setProspectManagementEnabled;
use function Tests\setStudentManagementEnabled;

describe('permission groups', function (): void {
    it('does not report any disabled permission groups while Enterprise AI is enabled', function (): void {
        expect(array_intersect(Feature::getDisabledPermissionGroupNames(), Feature::EnterpriseAi->getPermissionGroupNames()))->toBeEmpty();
    });

    it('reports the Enterprise AI permission groups as disabled while Enterprise AI is disabled', function (): void {
        setEnterpriseAiEnabled(false);

        expect(Feature::getDisabledPermissionGroupNames())->toContain(...Feature::EnterpriseAi->getPermissionGroupNames());
    });

    it('reports the Student Management permission groups as disabled only while Student Management is disabled', function (): void {
        expect(array_intersect(Feature::getDisabledPermissionGroupNames(), Feature::StudentManagement->getPermissionGroupNames()))->toBeEmpty();

        setStudentManagementEnabled(false);

        expect(Feature::StudentManagement->getPermissionGroupNames())->toEqualCanonicalizing(['Student', 'Enrollment', 'Program', 'Hold', 'SIS Data Pipeline', 'Record Sync'])
            ->and(Feature::getDisabledPermissionGroupNames())->toContain(...Feature::StudentManagement->getPermissionGroupNames());
    });

    it('reports the Prospect Management permission groups as disabled only while Prospect Management is disabled', function (): void {
        expect(array_intersect(Feature::getDisabledPermissionGroupNames(), Feature::ProspectManagement->getPermissionGroupNames()))->toBeEmpty();

        setProspectManagementEnabled(false);

        expect(Feature::ProspectManagement->getPermissionGroupNames())->toEqualCanonicalizing(['Prospect', 'Organization'])
            ->and(Feature::getDisabledPermissionGroupNames())->toContain(...Feature::ProspectManagement->getPermissionGroupNames());
    });
});

describe('importers and exporters', function (): void {
    it('does not report any disabled importers or exporters while Enterprise AI is enabled', function (): void {
        expect(array_intersect(Feature::getDisabledImporterAndExporterClasses(), Feature::EnterpriseAi->getImporterAndExporterClasses()))->toBeEmpty();
    });

    it('reports the Enterprise AI importers and exporters as disabled while Enterprise AI is disabled', function (): void {
        setEnterpriseAiEnabled(false);

        expect(Feature::getDisabledImporterAndExporterClasses())->toContain(...Feature::EnterpriseAi->getImporterAndExporterClasses());
    });

    it('reports the student importers and exporters as disabled only while Student Management is disabled', function (): void {
        expect(array_intersect(Feature::getDisabledImporterAndExporterClasses(), Feature::StudentManagement->getImporterAndExporterClasses()))->toBeEmpty();

        setStudentManagementEnabled(false);

        expect(Feature::StudentManagement->getImporterAndExporterClasses())->toHaveCount(15)
            ->and(Feature::getDisabledImporterAndExporterClasses())->toContain(...Feature::StudentManagement->getImporterAndExporterClasses());
    });

    it('reports the prospect importers and exporters as disabled only while Prospect Management is disabled', function (): void {
        expect(array_intersect(Feature::getDisabledImporterAndExporterClasses(), Feature::ProspectManagement->getImporterAndExporterClasses()))->toBeEmpty();

        setProspectManagementEnabled(false);

        expect(Feature::ProspectManagement->getImporterAndExporterClasses())->toEqualCanonicalizing([
            ProspectImporter::class,
            ProspectGroupSubjectImporter::class,
            ProspectExporter::class,
            MostRecentProspectsExporter::class,
            OrganizationImporter::class,
            OrganizationExporter::class,
        ])
            ->and(Feature::getDisabledImporterAndExporterClasses())->toContain(...Feature::ProspectManagement->getImporterAndExporterClasses());
    });
});

describe('student management gate', function (): void {
    it('is allowed by default', function (): void {
        expect(Gate::check('feature-student-management'))->toBeTrue();
    });

    it('follows the stored addon', function (): void {
        setStudentManagementEnabled(false);

        expect(Gate::check('feature-student-management'))->toBeFalse();
    });
});

describe('prospect management gate', function (): void {
    it('is allowed by default', function (): void {
        expect(Gate::check('feature-prospect-management'))->toBeTrue();
    });

    it('follows the stored addon', function (): void {
        setProspectManagementEnabled(false);

        expect(Gate::check('feature-prospect-management'))->toBeFalse();
    });
});
