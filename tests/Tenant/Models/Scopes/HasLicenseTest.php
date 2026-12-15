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
use AdvisingApp\StudentDataModel\Models\Student;
use App\Models\Scopes\HasLicense;
use App\Models\User;

use function Tests\setEnterpriseAiEnabled;
use function Tests\setStudentManagementEnabled;

it('matches no users when the license type is disabled', function (LicenseType | string $type): void {
    User::factory()->licensed(LicenseType::ConversationalAi)->create();

    setEnterpriseAiEnabled(false);

    expect(User::query()->tap(new HasLicense($type))->get())->toBeEmpty();
})->with([
    'enum' => LicenseType::ConversationalAi,
    'string' => LicenseType::ConversationalAi->value,
]);

it('matches no users when any type in a list is disabled', function (): void {
    User::factory()->licensed([LicenseType::RetentionCrm, LicenseType::ConversationalAi])->create();

    setEnterpriseAiEnabled(false);

    expect(User::query()->tap(new HasLicense([LicenseType::RetentionCrm, LicenseType::ConversationalAi]))->get())->toBeEmpty();
});

it('matches only users holding the license', function (): void {
    $licensed = User::factory()->licensed(LicenseType::ConversationalAi)->create();
    User::factory()->create();
    User::factory()->licensed(LicenseType::RetentionCrm)->create();

    $users = User::query()->tap(new HasLicense(LicenseType::ConversationalAi))->get();

    expect($users->modelKeys())->toBe([$licensed->getKey()]);
});

it('does not filter when no type is given', function (array | null $type): void {
    User::factory()->count(2)->create();
    User::factory()->licensed(LicenseType::ConversationalAi)->create();

    expect(User::query()->tap(new HasLicense($type))->count())->toBe(User::query()->count());
})->with([
    'null' => null,
    'empty array' => [[]],
]);

it('matches licensed users again once the license type is re-enabled', function (): void {
    $user = User::factory()->licensed(LicenseType::ConversationalAi)->create();

    setEnterpriseAiEnabled(false);

    expect(User::query()->tap(new HasLicense(LicenseType::ConversationalAi))->get())->toBeEmpty();

    setEnterpriseAiEnabled(true);

    expect(User::query()->tap(new HasLicense(LicenseType::ConversationalAi))->sole()->is($user))->toBeTrue();
});

it('matches no related users when the license type is disabled on a relation', function (): void {
    $student = Student::factory()->create();
    $user = User::factory()->licensed([LicenseType::RetentionCrm, LicenseType::ConversationalAi])->create();
    $student->careTeam()->attach($user);

    expect($student->careTeam()->get())->toHaveCount(1);

    setEnterpriseAiEnabled(false);

    expect($student->careTeam()->tap(new HasLicense(LicenseType::ConversationalAi))->get())->toBeEmpty();
});

it('does not throw for an unknown license type string', function (): void {
    User::factory()->licensed(LicenseType::ConversationalAi)->create();

    expect(User::query()->tap(new HasLicense('nonexistent'))->get())->toBeEmpty();
});

it('matches no users for the Retention CRM license while Student Management is disabled', function (): void {
    User::factory()->licensed(LicenseType::RetentionCrm)->create();
    $recruitmentUser = User::factory()->licensed(LicenseType::RecruitmentCrm)->create();

    setStudentManagementEnabled(false);

    expect(User::query()->tap(new HasLicense(LicenseType::RetentionCrm))->get())->toBeEmpty()
        ->and(User::query()->tap(new HasLicense(LicenseType::RecruitmentCrm))->sole()->is($recruitmentUser))->toBeTrue();
});
