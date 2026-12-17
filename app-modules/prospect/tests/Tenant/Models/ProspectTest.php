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
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Enums\RetentionCrmRestriction;
use App\Models\Scopes\LockedByConversionProspects;
use App\Models\User;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Tests\setStudentManagementEnabled;

it('is locked by conversion only while student management is enabled and the student exists', function (): void {
    $prospect = Prospect::factory()->for(Student::factory(), 'student')->create();

    setStudentManagementEnabled(true);

    expect($prospect->refresh()->isLockedByConversion())->toBeTrue();

    setStudentManagementEnabled(false);

    expect($prospect->refresh()->isLockedByConversion())->toBeFalse();

    setStudentManagementEnabled(true);

    expect(Prospect::factory()->create()->isLockedByConversion())->toBeFalse();
});

it('is not locked when the student is archived', function (): void {
    setStudentManagementEnabled(true);

    $student = Student::factory()->create();
    $prospect = Prospect::factory()->for($student, 'student')->create();

    expect($prospect->refresh()->isLockedByConversion())->toBeTrue();

    $student->delete();

    expect($prospect->refresh()->isLockedByConversion())->toBeFalse();
});

it('stays locked for a care team restricted user who cannot see the student', function (): void {
    setStudentManagementEnabled(true);

    $student = Student::factory()->create();
    $prospect = Prospect::factory()->for($student, 'student')->create();

    $user = User::factory()->licensed(LicenseType::cases())->create([
        'retention_crm_restriction' => RetentionCrmRestriction::CareTeamMember,
    ]);

    actingAs($user);

    expect(Student::find($student->sisid))->toBeNull()
        ->and($prospect->refresh()->isLockedByConversion())->toBeTrue();
});

it('stays locked for a user without a student license who cannot see the student', function (): void {
    setStudentManagementEnabled(true);

    $student = Student::factory()->create();
    $prospect = Prospect::factory()->for($student, 'student')->create();

    actingAs(User::factory()->licensed([LicenseType::RecruitmentCrm])->create());

    expect(Student::find($student->sisid))->toBeNull()
        ->and($prospect->refresh()->isLockedByConversion())->toBeTrue();
});

it('scopes to locked prospects only while student management is enabled', function (): void {
    $locked = Prospect::factory()->for(Student::factory(), 'student')->create();
    $unlocked = Prospect::factory()->create();

    setStudentManagementEnabled(true);

    expect(Prospect::query()->tap(new LockedByConversionProspects())->pluck('id')->all())
        ->toContain($locked->getKey())
        ->not->toContain($unlocked->getKey());

    setStudentManagementEnabled(false);

    expect(Prospect::query()->tap(new LockedByConversionProspects())->exists())->toBeFalse();
});

it('does not query students for a prospect that was never converted', function (): void {
    setStudentManagementEnabled(true);

    $prospect = Prospect::factory()->create();

    DB::enableQueryLog();

    $isLocked = $prospect->isLockedByConversion();

    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($isLocked)->toBeFalse()
        ->and($queries)->toBeEmpty();
});
