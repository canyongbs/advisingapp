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
use AdvisingApp\Task\Models\Task;
use App\Enums\RetentionCrmRestriction;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

use function Pest\Laravel\actingAs;
use function Tests\setStudentManagementEnabled;

it('allows tasks for a converted prospect while student management is off', function (): void {
    $user = User::factory()->licensed(LicenseType::cases())->create();
    $user->givePermissionTo(['task.create', 'task.*.update']);

    setStudentManagementEnabled(false);

    $prospect = Prospect::factory()->for(Student::factory(), 'student')->create();
    $task = Task::factory()->for($prospect, 'concern')->create(['created_by' => $user->getKey()]);

    expect(Gate::forUser($user)->inspect('create', [Task::class, $prospect])->allowed())->toBeTrue()
        ->and(Gate::forUser($user)->inspect('update', $task)->allowed())->toBeTrue();
});

it('denies tasks for a converted prospect while student management is on', function (): void {
    setStudentManagementEnabled(true);

    $user = User::factory()->licensed(LicenseType::cases())->create();
    $user->givePermissionTo(['task.create', 'task.*.update']);

    $prospect = Prospect::factory()->for(Student::factory(), 'student')->create();
    $task = Task::factory()->for($prospect, 'concern')->create(['created_by' => $user->getKey()]);

    expect(Gate::forUser($user)->inspect('create', [Task::class, $prospect])->message())
        ->toBe('You cannot create tasks for a Prospect that has been converted to a Student.')
        ->and(Gate::forUser($user)->inspect('update', $task)->message())
        ->toBe('You cannot edit this task as the related Prospect has been converted to a Student.');
});

it('denies tasks for a converted prospect to a care team restricted user who cannot see the student', function (): void {
    setStudentManagementEnabled(true);

    $student = Student::factory()->create();
    $prospect = Prospect::factory()->for($student, 'student')->create();

    $user = User::factory()->licensed(LicenseType::cases())->create([
        'retention_crm_restriction' => RetentionCrmRestriction::CareTeamMember,
    ]);
    $user->givePermissionTo('task.create');

    actingAs($user);

    expect(Student::find($student->sisid))->toBeNull()
        ->and(Gate::forUser($user)->inspect('create', [Task::class, $prospect])->message())
        ->toBe('You cannot create tasks for a Prospect that has been converted to a Student.');
});
