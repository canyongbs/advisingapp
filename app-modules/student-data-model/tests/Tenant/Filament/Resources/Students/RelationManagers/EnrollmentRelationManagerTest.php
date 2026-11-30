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

use AdvisingApp\StudentDataModel\Filament\Filters\EnrollmentTermFilter;
use AdvisingApp\StudentDataModel\Filament\Resources\Students\Pages\ViewStudent;
use AdvisingApp\StudentDataModel\Filament\Resources\Students\RelationManagers\EnrollmentsRelationManager;
use AdvisingApp\StudentDataModel\Models\Enrollment;
use AdvisingApp\StudentDataModel\Models\Student;
use AdvisingApp\StudentDataModel\Models\Term;
use AdvisingApp\StudentDataModel\Settings\ManageStudentConfigurationSettings;
use App\Features\EnrollmentStatusFeature;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Support\Str;
use Livewire\Livewire;

use function Tests\asSuperAdmin;

it('can filter by name search', function (): void {
    asSuperAdmin();

    $regularEnrollment = Enrollment::factory()->state([
        'name' => 'Regular Course Name',
    ]);

    $searchableEnrollment = Enrollment::factory()->state([
        'name' => 'Unique Course Name',
    ]);

    $student = Student::factory()
        ->has($regularEnrollment, 'enrollments')
        ->has($searchableEnrollment, 'enrollments')
        ->create();

    Livewire::test(EnrollmentsRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => ViewStudent::class,
    ])
        ->assertCanSeeTableRecords($student->enrollments)
        ->searchTable('Unique')
        ->assertCanSeeTableRecords([$student->enrollments->where('name', 'Unique Course Name')->first()])
        ->assertCanNotSeeTableRecords([$student->enrollments->where('name', 'Regular Course Name')->first()]);
});

describe('sis term id', function (): void {
    beforeEach(function (): void {
        asSuperAdmin();

        $studentConfigurationSettings = app(ManageStudentConfigurationSettings::class);
        $studentConfigurationSettings->is_enabled = true;
        $studentConfigurationSettings->save();
    });

    it('can create an enrollment with a `sis_term_id`', function (): void {
        $student = Student::factory()->create();

        Livewire::test(EnrollmentsRelationManager::class, [
            'ownerRecord' => $student,
            'pageClass' => ViewStudent::class,
        ])
            ->callAction(TestAction::make(CreateAction::class)->table(), [
                'sis_term_id' => '267',
            ])
            ->assertHasNoFormErrors();

        expect($student->enrollments()->sole()->sis_term_id)->toBe('267');
    });

    it('shows the `sis_term_id` when viewing an enrollment', function (): void {
        $student = Student::factory()->has(Enrollment::factory(['sis_term_id' => '267']), 'enrollments')->create();

        Livewire::test(EnrollmentsRelationManager::class, [
            'ownerRecord' => $student,
            'pageClass' => ViewStudent::class,
        ])
            ->mountAction(TestAction::make(ViewAction::class)->table($student->enrollments->sole()))
            ->assertSchemaComponentVisible('sis_term_id');
    });
});

describe('status', function (): void {
    beforeEach(function (): void {
        asSuperAdmin();

        $studentConfigurationSettings = app(ManageStudentConfigurationSettings::class);
        $studentConfigurationSettings->is_enabled = true;
        $studentConfigurationSettings->save();
    });

    it('can create an enrollment with a `status`', function (): void {
        EnrollmentStatusFeature::activate();

        $student = Student::factory()->create();

        Livewire::test(EnrollmentsRelationManager::class, [
            'ownerRecord' => $student,
            'pageClass' => ViewStudent::class,
        ])
            ->callAction(TestAction::make(CreateAction::class)->table(), [
                'status' => 'Withdrawn',
            ])
            ->assertHasNoFormErrors();

        expect($student->enrollments()->sole()->status)->toBe('Withdrawn');
    });

    it('can search by `status`', function (): void {
        EnrollmentStatusFeature::activate();

        $student = Student::factory()
            ->has(Enrollment::factory()->state(['status' => 'Withdrawn']), 'enrollments')
            ->has(Enrollment::factory()->state(['status' => 'Add']), 'enrollments')
            ->create();

        Livewire::test(EnrollmentsRelationManager::class, [
            'ownerRecord' => $student,
            'pageClass' => ViewStudent::class,
        ])
            ->searchTable('Withdrawn')
            ->assertCanSeeTableRecords([$student->enrollments->firstWhere('status', 'Withdrawn')])
            ->assertCanNotSeeTableRecords([$student->enrollments->firstWhere('status', 'Add')]);
    });

    it('shows the `status` column', function (): void {
        EnrollmentStatusFeature::activate();

        $student = Student::factory()->create();

        Livewire::test(EnrollmentsRelationManager::class, [
            'ownerRecord' => $student,
            'pageClass' => ViewStudent::class,
        ])
            ->assertTableColumnVisible('status');
    });

    it('hides the `status` column when `EnrollmentStatusFeature` is inactive', function (): void {
        EnrollmentStatusFeature::deactivate();

        $student = Student::factory()->create();

        Livewire::test(EnrollmentsRelationManager::class, [
            'ownerRecord' => $student,
            'pageClass' => ViewStudent::class,
        ])
            ->assertTableColumnHidden('status');
    });

    it('shows the `status` when viewing an enrollment', function (): void {
        EnrollmentStatusFeature::activate();

        $student = Student::factory()->has(Enrollment::factory(['status' => 'Withdrawn']), 'enrollments')->create();

        Livewire::test(EnrollmentsRelationManager::class, [
            'ownerRecord' => $student,
            'pageClass' => ViewStudent::class,
        ])
            ->mountAction(TestAction::make(ViewAction::class)->table($student->enrollments->sole()))
            ->assertSchemaComponentVisible('status');
    });

    it('hides the `status` when viewing an enrollment when `EnrollmentStatusFeature` is inactive', function (): void {
        EnrollmentStatusFeature::deactivate();

        $student = Student::factory()->has(Enrollment::factory(['status' => 'Withdrawn']), 'enrollments')->create();

        Livewire::test(EnrollmentsRelationManager::class, [
            'ownerRecord' => $student,
            'pageClass' => ViewStudent::class,
        ])
            ->mountAction(TestAction::make(ViewAction::class)->table($student->enrollments->sole()))
            ->assertSchemaComponentHidden('status');
    });
});

describe('terms', function (): void {
    beforeEach(function (): void {
        asSuperAdmin();
    });

    // The `id` is generated by the database unless given, so it is set here to keep it on the returned model.
    $createEnrollment = fn (Student $student, array $attributes): Enrollment => Enrollment::factory()->create([
        'id' => (string) Str::uuid(),
        'sisid' => $student->sisid,
        'sis_term_id' => null,
        'semester_name' => null,
        ...$attributes,
    ]);

    it('lists enrollments grouped by term, most recent first, with unassigned enrollments last', function () use ($createEnrollment): void {
        $student = Student::factory()->create();

        $olderTerm = Term::factory()->create(['start_date' => '2020-09-01']);
        $recentTerm = Term::factory()->create(['start_date' => '2021-09-01']);

        $unassignedEnrollment = $createEnrollment($student, ['semester_name' => 'Unmatched']);
        $olderEnrollment = $createEnrollment($student, ['sis_term_id' => $olderTerm->sis_term_id]);
        $recentEnrollment = $createEnrollment($student, ['sis_term_id' => $recentTerm->sis_term_id]);

        Livewire::test(EnrollmentsRelationManager::class, [
            'ownerRecord' => $student,
            'pageClass' => ViewStudent::class,
        ])
            ->assertCanSeeTableRecords([$recentEnrollment, $olderEnrollment, $unassignedEnrollment], inOrder: true);
    });

    it('can filter by term', function () use ($createEnrollment): void {
        $student = Student::factory()->create();

        $term = Term::factory()->create();
        $otherTerm = Term::factory()->create();

        $enrollment = $createEnrollment($student, ['sis_term_id' => $term->sis_term_id]);
        $otherEnrollment = $createEnrollment($student, ['sis_term_id' => $otherTerm->sis_term_id]);
        $unassignedEnrollment = $createEnrollment($student, ['semester_name' => 'Unmatched']);

        Livewire::test(EnrollmentsRelationManager::class, [
            'ownerRecord' => $student,
            'pageClass' => ViewStudent::class,
        ])
            ->filterTable('term', [$term->getKey()])
            ->assertCanSeeTableRecords([$enrollment])
            ->assertCanNotSeeTableRecords([$otherEnrollment, $unassignedEnrollment]);
    });

    it('can filter by unassigned enrollments alongside a term', function () use ($createEnrollment): void {
        $student = Student::factory()->create();

        $term = Term::factory()->create();
        $otherTerm = Term::factory()->create();

        $enrollment = $createEnrollment($student, ['sis_term_id' => $term->sis_term_id]);
        $otherEnrollment = $createEnrollment($student, ['sis_term_id' => $otherTerm->sis_term_id]);
        $unassignedEnrollment = $createEnrollment($student, ['semester_name' => 'Unmatched']);

        Livewire::test(EnrollmentsRelationManager::class, [
            'ownerRecord' => $student,
            'pageClass' => ViewStudent::class,
        ])
            ->filterTable('term', [EnrollmentTermFilter::UNASSIGNED])
            ->assertCanSeeTableRecords([$unassignedEnrollment])
            ->assertCanNotSeeTableRecords([$enrollment, $otherEnrollment])
            ->filterTable('term', [$term->getKey(), EnrollmentTermFilter::UNASSIGNED])
            ->assertCanSeeTableRecords([$enrollment, $unassignedEnrollment])
            ->assertCanNotSeeTableRecords([$otherEnrollment]);
    });

    it('offers the terms of the student enrollments, most recent first, and `Unassigned` as term filter options', function () use ($createEnrollment): void {
        $student = Student::factory()->create();

        $olderTerm = Term::factory()->create(['name' => 'FA-20', 'start_date' => '2020-09-01']);
        $recentTerm = Term::factory()->create(['name' => 'FA-21', 'start_date' => '2021-09-01']);
        $otherStudentTerm = Term::factory()->create();

        $createEnrollment($student, ['sis_term_id' => $olderTerm->sis_term_id]);
        $createEnrollment($student, ['sis_term_id' => $recentTerm->sis_term_id]);
        $createEnrollment(Student::factory()->create(), ['sis_term_id' => $otherStudentTerm->sis_term_id]);

        Livewire::test(EnrollmentsRelationManager::class, [
            'ownerRecord' => $student,
            'pageClass' => ViewStudent::class,
        ])
            ->assertTableFilterExists('term', fn (SelectFilter $filter): bool => $filter->getOptions() === [
                $recentTerm->getKey() => 'FA-21 (Sep 2021)',
                $olderTerm->getKey() => 'FA-20 (Sep 2020)',
                EnrollmentTermFilter::UNASSIGNED => 'Unassigned',
            ]);
    });

    it('shows the matched term in place of the semester name when viewing an enrollment', function () use ($createEnrollment): void {
        $student = Student::factory()->create();

        $term = Term::factory()->create(['name' => 'FA-20', 'start_date' => '2020-09-01']);

        $enrollment = $createEnrollment($student, ['sis_term_id' => $term->sis_term_id, 'semester_name' => 'Fall 2020']);

        Livewire::test(EnrollmentsRelationManager::class, [
            'ownerRecord' => $student,
            'pageClass' => ViewStudent::class,
        ])
            ->mountAction(TestAction::make(ViewAction::class)->table($enrollment))
            ->assertSchemaComponentExists('semester_name', checkComponentUsing: fn (TextEntry $entry): bool => $entry->getState() === 'FA-20 (Sep 2020)');
    });

    it('shows the semester name when viewing an enrollment without a matched term', function () use ($createEnrollment): void {
        $student = Student::factory()->create();

        $enrollment = $createEnrollment($student, ['semester_name' => 'Fall 2020']);

        Livewire::test(EnrollmentsRelationManager::class, [
            'ownerRecord' => $student,
            'pageClass' => ViewStudent::class,
        ])
            ->mountAction(TestAction::make(ViewAction::class)->table($enrollment))
            ->assertSchemaComponentExists('semester_name', checkComponentUsing: fn (TextEntry $entry): bool => $entry->getState() === 'Fall 2020');
    });
});
