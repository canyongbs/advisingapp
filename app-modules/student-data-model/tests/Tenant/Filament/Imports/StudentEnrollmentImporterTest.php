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

use AdvisingApp\StudentDataModel\Actions\CreateTemporaryStudentDataImportTables;
use AdvisingApp\StudentDataModel\Filament\Imports\StudentEnrollmentImporter;
use AdvisingApp\StudentDataModel\Filament\Imports\StudentImporter;
use AdvisingApp\StudentDataModel\Models\StudentDataImport;
use App\Features\EnrollmentStatusFeature;
use App\Models\Import;
use App\Models\User;
use Illuminate\Support\Facades\DB;

$createEnrollmentsImport = function (): Import {
    $user = User::factory()->create();

    $createImport = function (string $importer) use ($user): Import {
        $import = new Import();
        $import->user()->associate($user);
        $import->file_name = 'import.csv';
        $import->file_path = 'imports/import.csv';
        $import->importer = $importer;
        $import->total_rows = 1;
        $import->save();

        return $import;
    };

    $enrollmentsImport = $createImport(StudentEnrollmentImporter::class);

    $studentDataImport = new StudentDataImport();
    $studentDataImport->user()->associate($user);
    $studentDataImport->studentsImport()->associate($createImport(StudentImporter::class));
    $studentDataImport->enrollmentsImport()->associate($enrollmentsImport);
    $studentDataImport->save();

    app(CreateTemporaryStudentDataImportTables::class)->execute($studentDataImport);

    return $enrollmentsImport;
};

describe('status', function () use ($createEnrollmentsImport): void {
    it('imports the `status` of an enrollment into the import\'s enrollments table', function () use ($createEnrollmentsImport): void {
        EnrollmentStatusFeature::activate();

        $import = $createEnrollmentsImport();

        StudentEnrollmentImporter::test(import: $import)
            ->import(['sisid' => '12345678', 'status' => 'Dropped'])
            ->assertImported();

        expect(DB::table("import_{$import->getKey()}_enrollments")->sole()->status)->toBe('Dropped');
    });

    it('leaves the `status` empty for an enrollment imported without one', function () use ($createEnrollmentsImport): void {
        EnrollmentStatusFeature::activate();

        $import = $createEnrollmentsImport();

        StudentEnrollmentImporter::test(import: $import)
            ->import(['sisid' => '12345678'])
            ->assertImported();

        expect(DB::table("import_{$import->getKey()}_enrollments")->sole()->status)->toBeNull();
    });
});
