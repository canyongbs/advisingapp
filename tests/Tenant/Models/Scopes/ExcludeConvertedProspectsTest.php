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
use App\Models\Scopes\ExcludeConvertedProspects;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

use function Pest\Laravel\actingAs;
use function Tests\setStudentManagementEnabled;

it('includes converted prospects while student management is off', function (): void {
    $converted = Prospect::factory()->for(Student::factory(), 'student')->create();
    $unconverted = Prospect::factory()->create();

    setStudentManagementEnabled(false);

    expect(Prospect::query()->tap(new ExcludeConvertedProspects())->pluck('id')->all())
        ->toContain($converted->getKey(), $unconverted->getKey());
});

it('excludes converted prospects while student management is on', function (): void {
    setStudentManagementEnabled(true);

    $converted = Prospect::factory()->for(Student::factory(), 'student')->create();
    $unconverted = Prospect::factory()->create();

    $ids = Prospect::query()->tap(new ExcludeConvertedProspects())->pluck('id')->all();

    expect($ids)->toContain($unconverted->getKey())
        ->not->toContain($converted->getKey());
});

it('excludes converted prospects from a restricted user who cannot see the student', function (): void {
    setStudentManagementEnabled(true);

    $student = Student::factory()->create();
    $converted = Prospect::factory()->for($student, 'student')->create();

    $user = User::factory()->licensed(LicenseType::cases())->create([
        'retention_crm_restriction' => RetentionCrmRestriction::CareTeamMember,
    ]);

    actingAs($user);

    expect(Student::find($student->sisid))->toBeNull()
        ->and(Prospect::query()->tap(new ExcludeConvertedProspects())->pluck('id')->all())
        ->not->toContain($converted->getKey());
});

it('includes prospects whose student is archived', function (): void {
    setStudentManagementEnabled(true);

    $student = Student::factory()->create();
    $prospect = Prospect::factory()->for($student, 'student')->create();

    $student->delete();

    expect(Prospect::query()->tap(new ExcludeConvertedProspects())->pluck('id')->all())
        ->toContain($prospect->getKey());
});

it('excludes converted prospects from a user without a student license', function (): void {
    setStudentManagementEnabled(true);

    $student = Student::factory()->create();
    $converted = Prospect::factory()->for($student, 'student')->create();

    actingAs(User::factory()->licensed([LicenseType::RecruitmentCrm])->create());

    expect(Student::find($student->sisid))->toBeNull()
        ->and(Prospect::query()->tap(new ExcludeConvertedProspects())->pluck('id')->all())
        ->not->toContain($converted->getKey());
});

it('keeps every prospect selectable when a caller appends an orWhere inside a group while student management is off', function (): void {
    $current = Prospect::factory()->create();
    $other = Prospect::factory()->create();

    setStudentManagementEnabled(false);

    $ids = Prospect::query()
        ->where(fn (Builder $query) => $query->tap(new ExcludeConvertedProspects())->orWhere('id', $current->getKey()))
        ->pluck('id')
        ->all();

    expect($ids)->toContain($current->getKey(), $other->getKey());
});
