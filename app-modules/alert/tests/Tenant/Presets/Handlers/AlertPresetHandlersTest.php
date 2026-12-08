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

namespace AdvisingApp\Alert\Tests\Tenant;

use AdvisingApp\Alert\Actions\GenerateStudentAlertsView;
use AdvisingApp\Alert\Configurations\AdultLearnerAlertConfiguration;
use AdvisingApp\Alert\Configurations\CourseWithdrawalAlertConfiguration;
use AdvisingApp\Alert\Configurations\LowEarnedCreditPercentageAlertConfiguration;
use AdvisingApp\Alert\Configurations\MultipleCourseWithdrawalsAlertConfiguration;
use AdvisingApp\Alert\Configurations\NewStudentAlertConfiguration;
use AdvisingApp\Alert\Database\Factories\Configurations\LowEarnedCreditPercentageAlertConfigurationFactory;
use AdvisingApp\Alert\Models\AlertConfiguration;
use AdvisingApp\Alert\Models\StudentAlert;
use AdvisingApp\Alert\Presets\AlertPreset;
use AdvisingApp\Concern\Enums\SystemConcernStatusClassification;
use AdvisingApp\Concern\Models\Concern;
use AdvisingApp\Concern\Models\ConcernStatus;
use AdvisingApp\Engagement\Enums\EngagementResponseStatus;
use AdvisingApp\Engagement\Models\EngagementResponse;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\StudentDataModel\Models\Enrollment;
use AdvisingApp\StudentDataModel\Models\Student;
use AdvisingApp\StudentDataModel\Models\Term;
use App\Features\EnrollmentStatusFeature;
use App\Features\ExcludeUnfinishedCourseEnrollmentsFeature;
use App\Features\MatchedEnrolledTermsFeature;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\travelTo;

beforeEach(function (): void {
    DB::statement('DROP VIEW IF EXISTS student_alerts');
});

it('can identify students with D or F grades (DorfGradePresetHandler)', function (): void {
    $alertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::DorfGrade])
        ->enabled()
        ->create();

    $studentWithD = Student::factory()
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'D']), 'enrollments')
        ->create();

    $studentWithF = Student::factory()
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'F']), 'enrollments')
        ->create();

    $studentWithLowercaseD = Student::factory()
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'd']), 'enrollments')
        ->create();

    $studentWithA = Student::factory()
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'A']), 'enrollments')
        ->create();

    $studentWithB = Student::factory()
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'B']), 'enrollments')
        ->create();

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWithD->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWithF->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWithLowercaseD->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    expect(StudentAlert::where('sisid', $studentWithA->sisid)->exists())->toBeFalse();
    expect(StudentAlert::where('sisid', $studentWithB->sisid)->exists())->toBeFalse();
});

it('can identify students with multiple D or F grades (MultipleDorfGradesPresetHandler)', function (): void {
    $alertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::MultipleDorfGrades])
        ->enabled()
        ->create();

    $studentWithMultipleDorF = Student::factory()
        ->has(
            Enrollment::factory()
                ->count(2)
                ->sequence(
                    ['crse_grade_off' => 'D'],
                    ['crse_grade_off' => 'F']
                ),
            'enrollments'
        )
        ->create();

    $studentWithSingleD = Student::factory()
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'D']), 'enrollments')
        ->create();

    $studentWithoutDorF = Student::factory()
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'A']), 'enrollments')
        ->create();

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWithMultipleDorF->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    expect(StudentAlert::where('sisid', $studentWithSingleD->sisid)->exists())->toBeFalse();
    expect(StudentAlert::where('sisid', $studentWithoutDorF->sisid)->exists())->toBeFalse();
});

it('can identify students with W grade (CourseWithdrawalPresetHandler)', function (): void {
    $alertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::CourseWithdrawal])
        ->enabled()
        ->create();

    $studentWithW = Student::factory()
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'W']), 'enrollments')
        ->create();

    $studentWithLowercaseW = Student::factory()
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'w']), 'enrollments')
        ->create();

    $studentWithA = Student::factory()
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'A']), 'enrollments')
        ->create();

    $studentWithD = Student::factory()
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'D']), 'enrollments')
        ->create();

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWithW->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWithLowercaseW->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    expect(StudentAlert::where('sisid', $studentWithA->sisid)->exists())->toBeFalse();
    expect(StudentAlert::where('sisid', $studentWithD->sisid)->exists())->toBeFalse();
});

it('can identify students with multiple W grades (MultipleCourseWithdrawalsPresetHandler)', function (): void {
    $alertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::MultipleCourseWithdrawals])
        ->enabled()
        ->create();

    $studentWithMultipleW = Student::factory()
        ->has(
            Enrollment::factory()
                ->count(2)
                ->sequence(
                    ['crse_grade_off' => 'W', 'class_nbr' => '12345'],
                    ['crse_grade_off' => 'W', 'class_nbr' => '12346']
                ),
            'enrollments'
        )
        ->create();

    $studentWithSingleW = Student::factory()
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'W']), 'enrollments')
        ->create();

    $studentWithoutW = Student::factory()
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'A']), 'enrollments')
        ->create();

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWithMultipleW->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    expect(StudentAlert::where('sisid', $studentWithSingleW->sisid)->exists())->toBeFalse();
    expect(StudentAlert::where('sisid', $studentWithoutW->sisid)->exists())->toBeFalse();
});

it('can identify students with repeated course attempts (RepeatedCourseAttemptPresetHandler)', function (): void {
    $alertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::RepeatedCourseAttempt])
        ->enabled()
        ->create();

    $sameClassNbr = '10001';
    $studentWithRepeatedCourse = Student::factory()
        ->has(
            Enrollment::factory()
                ->count(2)
                ->sequence(
                    ['class_nbr' => $sameClassNbr, 'crse_grade_off' => 'D'],
                    ['class_nbr' => $sameClassNbr, 'crse_grade_off' => 'C']
                ),
            'enrollments'
        )
        ->create();

    $studentWithoutRepeatedCourse = Student::factory()
        ->has(
            Enrollment::factory()
                ->count(2)
                ->sequence(
                    ['class_nbr' => '10002'],
                    ['class_nbr' => '10003']
                ),
            'enrollments'
        )
        ->create();

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWithRepeatedCourse->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    expect(StudentAlert::where('sisid', $studentWithoutRepeatedCourse->sisid)->exists())->toBeFalse();
});

it('can identify first generation students (FirstGenerationStudentPresetHandler)', function (): void {
    $alertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::FirstGenerationStudent])
        ->enabled()
        ->create();

    $firstGenStudent1 = Student::factory()->create([
        'firstgen' => true,
    ]);

    $firstGenStudent2 = Student::factory()->create([
        'firstgen' => 1,
    ]);

    $nonFirstGenStudent1 = Student::factory()->create([
        'firstgen' => false,
    ]);

    $nonFirstGenStudent2 = Student::factory()->create([
        'firstgen' => 0,
    ]);

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $firstGenStudent1->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    assertDatabaseHas('student_alerts', [
        'sisid' => $firstGenStudent2->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    expect(StudentAlert::where('sisid', $nonFirstGenStudent1->sisid)->exists())->toBeFalse();
    expect(StudentAlert::where('sisid', $nonFirstGenStudent2->sisid)->exists())->toBeFalse();
});

it('can identify adult learners with default minimum age (AdultLearnerPresetHandler)', function (): void {
    $config = AdultLearnerAlertConfiguration::factory()->create(['minimum_age' => 24]);

    $alertConfig = AlertConfiguration::factory()
        ->state([
            'preset' => AlertPreset::AdultLearner,
            'configuration_id' => $config->id,
            'configuration_type' => $config->getMorphClass(),
        ])
        ->enabled()
        ->create();

    $currentYear = now()->year;

    $adultLearner = Student::factory()->create([
        'birthdate' => ($currentYear - 25) . '-01-01',
    ]);

    $studentAtThreshold = Student::factory()->create([
        'birthdate' => ($currentYear - 24) . '-01-01',
    ]);

    $youngStudent = Student::factory()->create([
        'birthdate' => ($currentYear - 20) . '-01-01',
    ]);

    $studentBelowThreshold = Student::factory()->create([
        'birthdate' => ($currentYear - 23) . '-01-01',
    ]);

    $studentNoBirthdate = Student::factory()->create([
        'birthdate' => null,
    ]);

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $adultLearner->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentAtThreshold->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    expect(StudentAlert::where('sisid', $youngStudent->sisid)->exists())->toBeFalse();
    expect(StudentAlert::where('sisid', $studentBelowThreshold->sisid)->exists())->toBeFalse();
    expect(StudentAlert::where('sisid', $studentNoBirthdate->sisid)->exists())->toBeFalse();
});

it('can identify adult learners with custom minimum age (AdultLearnerPresetHandler)', function (): void {
    $config = AdultLearnerAlertConfiguration::factory()->create(['minimum_age' => 30]);

    $alertConfig = AlertConfiguration::factory()
        ->state([
            'preset' => AlertPreset::AdultLearner,
            'configuration_id' => $config->id,
            'configuration_type' => $config->getMorphClass(),
        ])
        ->enabled()
        ->create();

    $currentYear = now()->year;

    $olderStudent = Student::factory()->create([
        'birthdate' => ($currentYear - 35) . '-01-01',
    ]);

    $studentAtThreshold = Student::factory()->create([
        'birthdate' => ($currentYear - 30) . '-01-01',
    ]);

    $studentBelowThreshold = Student::factory()->create([
        'birthdate' => ($currentYear - 25) . '-01-01',
    ]);

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $olderStudent->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentAtThreshold->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    expect(StudentAlert::where('sisid', $studentBelowThreshold->sisid)->exists())->toBeFalse();
});

it('can identify new students with default semester count (NewStudentPresetHandler)', function (): void {
    $config = NewStudentAlertConfiguration::factory()->create(['number_of_semesters' => 1]);

    $alertConfig = AlertConfiguration::factory()
        ->state([
            'preset' => AlertPreset::NewStudent,
            'configuration_id' => $config->id,
            'configuration_type' => $config->getMorphClass(),
        ])
        ->enabled()
        ->create();

    $newStudent = Student::factory()
        ->has(Enrollment::factory()->state(['semester_code' => '4201']), 'enrollments')
        ->create();

    $studentWith2Semesters = Student::factory()
        ->has(
            Enrollment::factory()
                ->count(2)
                ->sequence(
                    ['semester_code' => '4201'],
                    ['semester_code' => '4202']
                ),
            'enrollments'
        )
        ->create();

    $studentWith3Semesters = Student::factory()
        ->has(
            Enrollment::factory()
                ->count(3)
                ->sequence(
                    ['semester_code' => '4201'],
                    ['semester_code' => '4202'],
                    ['semester_code' => '4203']
                ),
            'enrollments'
        )
        ->create();

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $newStudent->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    expect(StudentAlert::where('sisid', $studentWith2Semesters->sisid)->exists())->toBeFalse();
    expect(StudentAlert::where('sisid', $studentWith3Semesters->sisid)->exists())->toBeFalse();
});

it('can identify new students with custom semester count (NewStudentPresetHandler)', function (): void {
    $config = NewStudentAlertConfiguration::factory()->create(['number_of_semesters' => 3]);

    $alertConfig = AlertConfiguration::factory()
        ->state([
            'preset' => AlertPreset::NewStudent,
            'configuration_id' => $config->id,
            'configuration_type' => $config->getMorphClass(),
        ])
        ->enabled()
        ->create();

    $studentWith1Semester = Student::factory()
        ->has(Enrollment::factory()->state(['semester_code' => '4201']), 'enrollments')
        ->create();

    $studentWith3Semesters = Student::factory()
        ->has(
            Enrollment::factory()
                ->count(3)
                ->sequence(
                    ['semester_code' => '4201'],
                    ['semester_code' => '4202'],
                    ['semester_code' => '4203']
                ),
            'enrollments'
        )
        ->create();

    $studentWith4Semesters = Student::factory()
        ->has(
            Enrollment::factory()
                ->count(4)
                ->sequence(
                    ['semester_code' => '4201'],
                    ['semester_code' => '4202'],
                    ['semester_code' => '4203'],
                    ['semester_code' => '4204']
                ),
            'enrollments'
        )
        ->create();

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWith1Semester->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWith3Semesters->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    expect(StudentAlert::where('sisid', $studentWith4Semesters->sisid)->exists())->toBeFalse();
});

it('correctly handles multiple enabled alert configurations simultaneously', function (): void {
    $dorfConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::DorfGrade])
        ->enabled()
        ->create();

    $withdrawalConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::CourseWithdrawal])
        ->enabled()
        ->create();

    $firstGenConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::FirstGenerationStudent])
        ->enabled()
        ->create();

    $multiAlertStudent = Student::factory()
        ->state(['firstgen' => true])
        ->has(
            Enrollment::factory()
                ->count(2)
                ->sequence(
                    ['crse_grade_off' => 'D'],
                    ['crse_grade_off' => 'W']
                ),
            'enrollments'
        )
        ->create();

    $singleAlertStudent = Student::factory()
        ->state(['firstgen' => false])
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'D']), 'enrollments')
        ->create();

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $multiAlertStudent->sisid,
        'alert_configuration_id' => $dorfConfig->id,
    ]);

    assertDatabaseHas('student_alerts', [
        'sisid' => $multiAlertStudent->sisid,
        'alert_configuration_id' => $withdrawalConfig->id,
    ]);

    assertDatabaseHas('student_alerts', [
        'sisid' => $multiAlertStudent->sisid,
        'alert_configuration_id' => $firstGenConfig->id,
    ]);

    assertDatabaseHas('student_alerts', [
        'sisid' => $singleAlertStudent->sisid,
        'alert_configuration_id' => $dorfConfig->id,
    ]);

    expect(StudentAlert::where('sisid', $singleAlertStudent->sisid)->count())->toBe(1);
    expect(StudentAlert::where('sisid', $multiAlertStudent->sisid)->count())->toBe(3);
});

it('only includes enabled alert configurations in the view', function (): void {
    $enabledConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::DorfGrade])
        ->enabled()
        ->create();

    $disabledConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::CourseWithdrawal])
        ->disabled()
        ->create();

    $student = Student::factory()
        ->has(
            Enrollment::factory()
                ->count(2)
                ->sequence(
                    ['crse_grade_off' => 'D'],
                    ['crse_grade_off' => 'W']
                ),
            'enrollments'
        )
        ->create();

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $student->sisid,
        'alert_configuration_id' => $enabledConfig->id,
    ]);

    expect(StudentAlert::where('alert_configuration_id', $disabledConfig->id)->exists())->toBeFalse();
});

it('creates an empty view when no alert configurations are enabled', function (): void {
    AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::DorfGrade])
        ->disabled()
        ->create();

    AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::CourseWithdrawal])
        ->disabled()
        ->create();

    app(GenerateStudentAlertsView::class)->execute();

    expect(StudentAlert::count())->toBe(0);

    $result = DB::select('SELECT * FROM student_alerts');
    expect($result)->toBeArray()->toBeEmpty();
});

it('excludes soft-deleted enrollments from alert detection', function (): void {
    AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::DorfGrade])
        ->enabled()
        ->create();

    $student = Student::factory()->create([
        'sisid' => 'TEST123',
        'first' => 'Test',
        'last' => 'Student',
        'full_name' => 'Test Student',
    ]);

    Enrollment::factory()
        ->for($student, 'student')
        ->create([
            'crse_grade_off' => 'D',
            'deleted_at' => now(),
        ]);

    expect(Enrollment::where('sisid', 'TEST123')->count())->toBe(0);
    expect(Enrollment::withTrashed()->where('sisid', 'TEST123')->count())->toBe(1);

    app(GenerateStudentAlertsView::class)->execute();

    expect(StudentAlert::where('sisid', 'TEST123')->exists())->toBeFalse();
});

it('excludes soft-deleted students from alert detection', function (): void {
    AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::FirstGenerationStudent])
        ->enabled()
        ->create();

    $student = Student::factory()->create([
        'firstgen' => true,
    ]);
    $student->delete();

    app(GenerateStudentAlertsView::class)->execute();

    expect(StudentAlert::where('sisid', $student->sisid)->exists())->toBeFalse();
});

it('has correct StudentAlert model relationships', function (): void {
    $alertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::DorfGrade])
        ->enabled()
        ->create();

    $student = Student::factory()
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'D']), 'enrollments')
        ->create();

    app(GenerateStudentAlertsView::class)->execute();

    $studentAlert = StudentAlert::where('sisid', $student->sisid)->first();

    expect($studentAlert)->not->toBeNull();

    expect($studentAlert->student)->not->toBeNull();
    expect($studentAlert->student->sisid)->toBe($student->sisid);
    expect($studentAlert->student)->toBeInstanceOf(Student::class);

    expect($studentAlert->alertConfiguration)->not->toBeNull();
    expect($studentAlert->alertConfiguration->id)->toBe($alertConfig->id);
    expect($studentAlert->alertConfiguration)->toBeInstanceOf(AlertConfiguration::class);

    $alerts = StudentAlert::where('sisid', $student->sisid)->get();
    expect($alerts->count())->toBe(1);
    expect($alerts->first()->alert_configuration_id)->toBe($alertConfig->id);
});

it('has correct inverse relationships from Student and AlertConfiguration', function (): void {
    $alertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::DorfGrade])
        ->enabled()
        ->create();

    $student = Student::factory()
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'D']), 'enrollments')
        ->create();

    app(GenerateStudentAlertsView::class)->execute();

    $studentAlerts = $student->studentAlerts;
    expect($studentAlerts)->toHaveCount(1);
    expect($studentAlerts->first()->alert_configuration_id)->toBe($alertConfig->id);

    $configAlerts = $alertConfig->studentAlerts;
    expect($configAlerts)->toHaveCount(1);
    expect($configAlerts->first()->sisid)->toBe($student->sisid);
});

it('excludes students with null semester_code from new student detection', function (): void {
    $config = NewStudentAlertConfiguration::factory()->create(['number_of_semesters' => 1]);

    AlertConfiguration::factory()
        ->state([
            'preset' => AlertPreset::NewStudent,
            'configuration_id' => $config->id,
            'configuration_type' => $config->getMorphClass(),
        ])
        ->enabled()
        ->create();

    $studentWithNullSemester = Student::factory()
        ->has(Enrollment::factory()->state(['semester_code' => null]), 'enrollments')
        ->create();

    app(GenerateStudentAlertsView::class)->execute();

    expect(StudentAlert::where('sisid', $studentWithNullSemester->sisid)->exists())->toBeFalse();
});

it('counts the matched terms of new students, otherwise their semester codes', function (): void {
    $config = NewStudentAlertConfiguration::factory()->create(['number_of_semesters' => 1]);

    $alertConfig = AlertConfiguration::factory()
        ->state([
            'preset' => AlertPreset::NewStudent,
            'configuration_id' => $config->id,
            'configuration_type' => $config->getMorphClass(),
        ])
        ->enabled()
        ->create();

    $fallTerm = Term::factory()->create(['name' => 'FA-20']);
    $springTerm = Term::factory()->create(['name' => 'SP-21']);

    $enroll = fn (Student $student, array $attributes): Enrollment => Enrollment::factory()->for($student, 'student')->create([
        'sis_term_id' => null,
        'semester_code' => null,
        'semester_name' => null,
        ...$attributes,
    ]);

    $studentWithOneTermOfCodes = Student::factory()->create();
    $enroll($studentWithOneTermOfCodes, ['sis_term_id' => $fallTerm->sis_term_id, 'semester_code' => '4201']);
    $enroll($studentWithOneTermOfCodes, ['sis_term_id' => $fallTerm->sis_term_id, 'semester_code' => '4202']);

    $studentWithOnlySisTermId = Student::factory()->create();
    $enroll($studentWithOnlySisTermId, ['sis_term_id' => $fallTerm->sis_term_id]);

    $studentWithTwoTermsByName = Student::factory()->create();
    $enroll($studentWithTwoTermsByName, ['semester_name' => 'fa-20']);
    $enroll($studentWithTwoTermsByName, ['semester_name' => 'SP-21']);

    $studentWithMatchedAndUnmatchedTerms = Student::factory()->create();
    $enroll($studentWithMatchedAndUnmatchedTerms, ['sis_term_id' => $springTerm->sis_term_id, 'semester_code' => '4202']);
    $enroll($studentWithMatchedAndUnmatchedTerms, ['semester_code' => '4203', 'semester_name' => 'Unmatched']);

    $studentWithoutTermDetails = Student::factory()->create();
    $enroll($studentWithoutTermDetails, ['semester_name' => 'Unmatched']);

    app(GenerateStudentAlertsView::class)->execute();

    expect(StudentAlert::query()->where('alert_configuration_id', $alertConfig->getKey())->pluck('sisid')->all())
        ->toEqualCanonicalizing([
            $studentWithOneTermOfCodes->sisid,
            $studentWithOnlySisTermId->sisid,
        ]);
});

it('counts the semester codes of new students when the feature is inactive', function (): void {
    MatchedEnrolledTermsFeature::deactivate();

    $config = NewStudentAlertConfiguration::factory()->create(['number_of_semesters' => 1]);

    $alertConfig = AlertConfiguration::factory()
        ->state([
            'preset' => AlertPreset::NewStudent,
            'configuration_id' => $config->id,
            'configuration_type' => $config->getMorphClass(),
        ])
        ->enabled()
        ->create();

    $term = Term::factory()->create();

    $studentWithOneTermOfCodes = Student::factory()->create();
    Enrollment::factory()->for($studentWithOneTermOfCodes, 'student')->create(['sis_term_id' => $term->sis_term_id, 'semester_code' => '4201']);
    Enrollment::factory()->for($studentWithOneTermOfCodes, 'student')->create(['sis_term_id' => $term->sis_term_id, 'semester_code' => '4202']);

    $studentWithOnlySisTermId = Student::factory()->create();
    Enrollment::factory()->for($studentWithOnlySisTermId, 'student')->create(['sis_term_id' => $term->sis_term_id, 'semester_code' => null]);

    $studentWithOneSemesterCode = Student::factory()->create();
    Enrollment::factory()->for($studentWithOneSemesterCode, 'student')->create(['semester_code' => '4201']);

    app(GenerateStudentAlertsView::class)->execute();

    expect(StudentAlert::query()->where('alert_configuration_id', $alertConfig->getKey())->pluck('sisid')->all())
        ->toBe([$studentWithOneSemesterCode->sisid]);
});

it('regenerates view correctly when execute is called multiple times', function (): void {
    $config1 = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::DorfGrade])
        ->enabled()
        ->create();

    Student::factory()
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'D']), 'enrollments')
        ->create();

    app(GenerateStudentAlertsView::class)->execute();

    expect(StudentAlert::count())->toBe(1);

    $config1->update(['is_enabled' => false]);
    app(GenerateStudentAlertsView::class)->execute();

    expect(StudentAlert::count())->toBe(0);
});

it('excludes students with no enrollments from enrollment-based alerts', function (): void {
    AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::DorfGrade])
        ->enabled()
        ->create();

    $studentWithoutEnrollments = Student::factory()->create();

    app(GenerateStudentAlertsView::class)->execute();

    expect(StudentAlert::where('sisid', $studentWithoutEnrollments->sisid)->exists())->toBeFalse();
});

it('handles empty database scenario (no students at all)', function (): void {
    AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::DorfGrade])
        ->enabled()
        ->create();

    AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::FirstGenerationStudent])
        ->enabled()
        ->create();

    app(GenerateStudentAlertsView::class)->execute();

    expect(StudentAlert::count())->toBe(0);

    $result = DB::select('SELECT * FROM student_alerts');
    expect($result)->toBeArray()->toBeEmpty();
});

it('handles scenario where alerts are enabled but no students match criteria', function (): void {
    AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::DorfGrade])
        ->enabled()
        ->create();

    Student::factory()
        ->count(5)
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'A']), 'enrollments')
        ->create();

    app(GenerateStudentAlertsView::class)->execute();

    expect(StudentAlert::count())->toBe(0);

    $result = DB::select('SELECT * FROM student_alerts');
    expect($result)->toBeArray()->toBeEmpty();
});

it('can identify students with new inbound messages (NewInboundMessagePresetHandler)', function (): void {
    $alertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::NewInboundMessage])
        ->enabled()
        ->create();

    $studentWithNewMessage = Student::factory()->create();

    EngagementResponse::factory()
        ->create([
            'sender_type' => 'student',
            'sender_id' => $studentWithNewMessage->sisid,
            'status' => EngagementResponseStatus::New,
        ]);

    $studentWithActionedMessage = Student::factory()->create();

    EngagementResponse::factory()
        ->create([
            'sender_type' => 'student',
            'sender_id' => $studentWithActionedMessage->sisid,
            'status' => EngagementResponseStatus::Actioned,
        ]);

    $studentWithoutMessages = Student::factory()->create();

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWithNewMessage->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    expect(StudentAlert::where('sisid', $studentWithNewMessage->sisid)->exists())->toBeTrue();
    expect(StudentAlert::where('sisid', $studentWithActionedMessage->sisid)->exists())->toBeFalse();
    expect(StudentAlert::where('sisid', $studentWithoutMessages->sisid)->exists())->toBeFalse();
});

it('can identify students with multiple new inbound messages (NewInboundMessagePresetHandler)', function (): void {
    $alertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::NewInboundMessage])
        ->enabled()
        ->create();

    $studentWithMultipleNewMessages = Student::factory()->create();

    EngagementResponse::factory()
        ->count(3)
        ->create([
            'sender_type' => 'student',
            'sender_id' => $studentWithMultipleNewMessages->sisid,
            'status' => EngagementResponseStatus::New,
        ]);

    $studentWithMixedMessages = Student::factory()->create();

    EngagementResponse::factory()
        ->create([
            'sender_type' => 'student',
            'sender_id' => $studentWithMixedMessages->sisid,
            'status' => EngagementResponseStatus::New,
        ]);

    EngagementResponse::factory()
        ->count(2)
        ->create([
            'sender_type' => 'student',
            'sender_id' => $studentWithMixedMessages->sisid,
            'status' => EngagementResponseStatus::Actioned,
        ]);

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWithMultipleNewMessages->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWithMixedMessages->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    expect(StudentAlert::where('sisid', $studentWithMultipleNewMessages->sisid)->count())->toBe(1);
    expect(StudentAlert::where('sisid', $studentWithMixedMessages->sisid)->count())->toBe(1);
});

it('excludes deleted engagement responses from new inbound message alerts (NewInboundMessagePresetHandler)', function (): void {
    $alertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::NewInboundMessage])
        ->enabled()
        ->create();

    $studentWithDeletedMessage = Student::factory()->create();

    $deletedResponse = EngagementResponse::factory()
        ->create([
            'sender_type' => 'student',
            'sender_id' => $studentWithDeletedMessage->sisid,
            'status' => EngagementResponseStatus::New,
        ]);

    $deletedResponse->delete();

    $studentWithActiveMessage = Student::factory()->create();

    EngagementResponse::factory()
        ->create([
            'sender_type' => 'student',
            'sender_id' => $studentWithActiveMessage->sisid,
            'status' => EngagementResponseStatus::New,
        ]);

    app(GenerateStudentAlertsView::class)->execute();

    expect(StudentAlert::where('sisid', $studentWithDeletedMessage->sisid)->exists())->toBeFalse();

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWithActiveMessage->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);
});

it('excludes deleted students from new inbound message alerts (NewInboundMessagePresetHandler)', function (): void {
    $alertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::NewInboundMessage])
        ->enabled()
        ->create();

    $deletedStudent = Student::factory()->create();

    EngagementResponse::factory()
        ->create([
            'sender_type' => 'student',
            'sender_id' => $deletedStudent->sisid,
            'status' => EngagementResponseStatus::New,
        ]);

    $deletedStudent->delete();

    $activeStudent = Student::factory()->create();

    EngagementResponse::factory()
        ->create([
            'sender_type' => 'student',
            'sender_id' => $activeStudent->sisid,
            'status' => EngagementResponseStatus::New,
        ]);

    app(GenerateStudentAlertsView::class)->execute();

    expect(StudentAlert::where('sisid', $deletedStudent->sisid)->exists())->toBeFalse();

    assertDatabaseHas('student_alerts', [
        'sisid' => $activeStudent->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);
});

it('only includes messages from students not prospects (NewInboundMessagePresetHandler)', function (): void {
    $alertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::NewInboundMessage])
        ->enabled()
        ->create();

    $student = Student::factory()->create();

    EngagementResponse::factory()
        ->create([
            'sender_type' => 'student',
            'sender_id' => $student->sisid,
            'status' => EngagementResponseStatus::New,
        ]);

    $prospect = Prospect::factory()->create();

    EngagementResponse::factory()
        ->create([
            'sender_type' => 'prospect',
            'sender_id' => $prospect->id,
            'status' => EngagementResponseStatus::New,
        ]);

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $student->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    expect(StudentAlert::count())->toBe(1);
});

it('handles scenario when new inbound message alert is disabled (NewInboundMessagePresetHandler)', function (): void {
    AlertConfiguration::factory()
        ->state([
            'preset' => AlertPreset::NewInboundMessage,
            'is_enabled' => false,
        ])
        ->create();

    $student = Student::factory()->create();

    EngagementResponse::factory()
        ->create([
            'sender_type' => 'student',
            'sender_id' => $student->sisid,
            'status' => EngagementResponseStatus::New,
        ]);

    app(GenerateStudentAlertsView::class)->execute();

    expect(StudentAlert::count())->toBe(0);
});

it('correctly updates alerts when engagement response status changes (NewInboundMessagePresetHandler)', function (): void {
    $alertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::NewInboundMessage])
        ->enabled()
        ->create();

    $student = Student::factory()->create();

    $response = EngagementResponse::factory()
        ->create([
            'sender_type' => 'student',
            'sender_id' => $student->sisid,
            'status' => EngagementResponseStatus::New,
        ]);

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $student->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    $response->update(['status' => EngagementResponseStatus::Actioned]);

    app(GenerateStudentAlertsView::class)->execute();

    expect(StudentAlert::where('sisid', $student->sisid)->exists())->toBeFalse();
});

it('can identify students with active concerns (ConcernRaisedPresetHandler)', function (): void {
    $alertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::ConcernRaised])
        ->enabled()
        ->create();

    $activeStatus = ConcernStatus::factory()->create([
        'classification' => SystemConcernStatusClassification::Active,
        'name' => 'Active',
    ]);

    $resolvedStatus = ConcernStatus::factory()->create([
        'classification' => SystemConcernStatusClassification::Resolved,
        'name' => 'Resolved',
    ]);

    $canceledStatus = ConcernStatus::factory()->create([
        'classification' => SystemConcernStatusClassification::Canceled,
        'name' => 'Canceled',
    ]);

    $studentWithActiveConcern = Student::factory()->create();
    Concern::factory()->create([
        'concern_type' => $studentWithActiveConcern->getMorphClass(),
        'concern_id' => $studentWithActiveConcern->getKey(),
        'status_id' => $activeStatus->id,
        'description' => 'Test active concern',
    ]);

    $studentWithResolvedConcern = Student::factory()->create();
    Concern::factory()->create([
        'concern_type' => $studentWithResolvedConcern->getMorphClass(),
        'concern_id' => $studentWithResolvedConcern->getKey(),
        'status_id' => $resolvedStatus->id,
        'description' => 'Test resolved concern',
    ]);

    $studentWithCanceledConcern = Student::factory()->create();
    Concern::factory()->create([
        'concern_type' => $studentWithCanceledConcern->getMorphClass(),
        'concern_id' => $studentWithCanceledConcern->getKey(),
        'status_id' => $canceledStatus->id,
        'description' => 'Test canceled concern',
    ]);

    $studentWithNoConcern = Student::factory()->create();

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWithActiveConcern->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    expect(StudentAlert::where('sisid', $studentWithActiveConcern->sisid)->exists())->toBeTrue();
    expect(StudentAlert::where('sisid', $studentWithResolvedConcern->sisid)->exists())->toBeFalse();
    expect(StudentAlert::where('sisid', $studentWithCanceledConcern->sisid)->exists())->toBeFalse();
    expect(StudentAlert::where('sisid', $studentWithNoConcern->sisid)->exists())->toBeFalse();
});

it('can identify students with multiple active concerns (ConcernRaisedPresetHandler)', function (): void {
    $alertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::ConcernRaised])
        ->enabled()
        ->create();

    $activeStatus = ConcernStatus::factory()->create([
        'classification' => SystemConcernStatusClassification::Active,
        'name' => 'Active',
    ]);

    $studentWithMultipleConcerns = Student::factory()->create();
    Concern::factory()
        ->count(3)
        ->create([
            'concern_type' => $studentWithMultipleConcerns->getMorphClass(),
            'concern_id' => $studentWithMultipleConcerns->getKey(),
            'status_id' => $activeStatus->id,
        ]);

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWithMultipleConcerns->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    expect(StudentAlert::where('sisid', $studentWithMultipleConcerns->sisid)->count())->toBe(1);
});

it('excludes soft-deleted concerns from concern raised detection (ConcernRaisedPresetHandler)', function (): void {
    $alertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::ConcernRaised])
        ->enabled()
        ->create();

    $activeStatus = ConcernStatus::factory()->create([
        'classification' => SystemConcernStatusClassification::Active,
        'name' => 'Active',
    ]);

    $studentWithDeletedConcern = Student::factory()->create();
    $concern = Concern::factory()->create([
        'concern_type' => $studentWithDeletedConcern->getMorphClass(),
        'concern_id' => $studentWithDeletedConcern->getKey(),
        'status_id' => $activeStatus->id,
        'description' => 'Test concern to be deleted',
    ]);
    $concern->delete();

    app(GenerateStudentAlertsView::class)->execute();

    expect(StudentAlert::where('sisid', $studentWithDeletedConcern->sisid)->exists())->toBeFalse();
});

it('identifies students with concerns of various active classifications (ConcernRaisedPresetHandler)', function (): void {
    $alertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::ConcernRaised])
        ->enabled()
        ->create();

    $activeStatus1 = ConcernStatus::factory()->create([
        'classification' => SystemConcernStatusClassification::Active,
        'name' => 'New',
    ]);

    $activeStatus2 = ConcernStatus::factory()->create([
        'classification' => SystemConcernStatusClassification::Active,
        'name' => 'In Progress',
    ]);

    $student1 = Student::factory()->create();
    Concern::factory()->create([
        'concern_type' => $student1->getMorphClass(),
        'concern_id' => $student1->getKey(),
        'status_id' => $activeStatus1->id,
    ]);

    $student2 = Student::factory()->create();
    Concern::factory()->create([
        'concern_type' => $student2->getMorphClass(),
        'concern_id' => $student2->getKey(),
        'status_id' => $activeStatus2->id,
    ]);

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $student1->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    assertDatabaseHas('student_alerts', [
        'sisid' => $student2->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);
});

it('handles students with mixed concern statuses (ConcernRaisedPresetHandler)', function (): void {
    $alertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::ConcernRaised])
        ->enabled()
        ->create();

    $activeStatus = ConcernStatus::factory()->create([
        'classification' => SystemConcernStatusClassification::Active,
        'name' => 'Active',
    ]);

    $resolvedStatus = ConcernStatus::factory()->create([
        'classification' => SystemConcernStatusClassification::Resolved,
        'name' => 'Resolved',
    ]);

    $studentWithMixedConcerns = Student::factory()->create();
    Concern::factory()->create([
        'concern_type' => $studentWithMixedConcerns->getMorphClass(),
        'concern_id' => $studentWithMixedConcerns->getKey(),
        'status_id' => $activeStatus->id,
        'description' => 'Active concern',
    ]);
    Concern::factory()->create([
        'concern_type' => $studentWithMixedConcerns->getMorphClass(),
        'concern_id' => $studentWithMixedConcerns->getKey(),
        'status_id' => $resolvedStatus->id,
        'description' => 'Resolved concern',
    ]);

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWithMixedConcerns->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    expect(StudentAlert::where('sisid', $studentWithMixedConcerns->sisid)->count())->toBe(1);
});

it('correctly combines concern raised alerts with other alert types', function (): void {
    $concernAlertConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::ConcernRaised])
        ->enabled()
        ->create();

    $dorfConfig = AlertConfiguration::factory()
        ->state(['preset' => AlertPreset::DorfGrade])
        ->enabled()
        ->create();

    $activeStatus = ConcernStatus::factory()->create([
        'classification' => SystemConcernStatusClassification::Active,
        'name' => 'Active',
    ]);

    $studentWithBoth = Student::factory()
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'D']), 'enrollments')
        ->create();
    Concern::factory()->create([
        'concern_type' => $studentWithBoth->getMorphClass(),
        'concern_id' => $studentWithBoth->getKey(),
        'status_id' => $activeStatus->id,
    ]);

    $studentWithConcernOnly = Student::factory()->create();
    Concern::factory()->create([
        'concern_type' => $studentWithConcernOnly->getMorphClass(),
        'concern_id' => $studentWithConcernOnly->getKey(),
        'status_id' => $activeStatus->id,
    ]);

    $studentWithGradeOnly = Student::factory()
        ->has(Enrollment::factory()->state(['crse_grade_off' => 'F']), 'enrollments')
        ->create();

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWithBoth->sisid,
        'alert_configuration_id' => $concernAlertConfig->id,
    ]);

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWithBoth->sisid,
        'alert_configuration_id' => $dorfConfig->id,
    ]);

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWithConcernOnly->sisid,
        'alert_configuration_id' => $concernAlertConfig->id,
    ]);

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentWithGradeOnly->sisid,
        'alert_configuration_id' => $dorfConfig->id,
    ]);

    expect(StudentAlert::where('sisid', $studentWithBoth->sisid)->count())->toBe(2);
    expect(StudentAlert::where('sisid', $studentWithConcernOnly->sisid)->count())->toBe(1);
    expect(StudentAlert::where('sisid', $studentWithGradeOnly->sisid)->count())->toBe(1);
});

it('can identify student with low earned credit percentage (LowEarnedCreditPercentageHandler)', function (): void {
    $config = LowEarnedCreditPercentageAlertConfiguration::factory()->create([
        'minimum_earned_credit_percentage' => 26,
    ]);

    $alertConfig = AlertConfiguration::factory()
        ->state([
            'preset' => AlertPreset::LowEarnedCreditPercentage,
            'configuration_id' => $config->id,
            'configuration_type' => $config->getMorphClass(),
        ])
        ->enabled()
        ->create();

    $studentBelowThreshold = Student::factory()->create();

    Enrollment::factory()->create([
        'sisid' => $studentBelowThreshold->sisid,
        'unt_taken' => 100,
        'unt_earned' => 20,
    ]);

    $studentJustBelowThreshold = Student::factory()->create();
    Enrollment::factory()->create([
        'sisid' => $studentJustBelowThreshold->sisid,
        'unt_taken' => 100,
        'unt_earned' => 25,
    ]);

    // Test that a student at the threshold does not get an alert
    $studentAtThreshold = Student::factory()->create();
    Enrollment::factory()->create([
        'sisid' => $studentAtThreshold->sisid,
        'unt_taken' => 100,
        'unt_earned' => 26,
    ]);

    $studentAboveThreshold = Student::factory()->create();
    Enrollment::factory()->create([
        'sisid' => $studentAboveThreshold->sisid,
        'unt_taken' => 100,
        'unt_earned' => 30,
    ]);

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentBelowThreshold->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentJustBelowThreshold->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    expect(StudentAlert::where('sisid', $studentAtThreshold->sisid)->exists())->toBeFalse();

    expect(StudentAlert::where('sisid', $studentAboveThreshold->sisid)->exists())->toBeFalse();
});

it('does not alert students with zero units taken (LowEarnedCreditPercentageHandler)', function (): void {
    $config = LowEarnedCreditPercentageAlertConfiguration::factory()->create([
        'minimum_earned_credit_percentage' => 50,
    ]);

    $alertConfig = AlertConfiguration::factory()
        ->state([
            'preset' => AlertPreset::LowEarnedCreditPercentage,
            'configuration_id' => $config->id,
            'configuration_type' => $config->getMorphClass(),
        ])
        ->enabled()
        ->create();

    $studentWithZeroTaken = Student::factory()->create();

    Enrollment::factory()->create([
        'sisid' => $studentWithZeroTaken->sisid,
        'unt_taken' => 0,
        'unt_earned' => 0,
    ]);

    app(GenerateStudentAlertsView::class)->execute();

    expect(StudentAlert::where('sisid', $studentWithZeroTaken->sisid)->exists())->toBeFalse();
});

it('can aggregate multiple enrollment rows per student (LowEarnedCreditPercentageHandler)', function (): void {
    $config = LowEarnedCreditPercentageAlertConfiguration::factory()->create([
        'minimum_earned_credit_percentage' => 60,
    ]);

    $alertConfig = AlertConfiguration::factory()
        ->state([
            'preset' => AlertPreset::LowEarnedCreditPercentage,
            'configuration_id' => $config->id,
            'configuration_type' => $config->getMorphClass(),
        ])
        ->enabled()
        ->create();

    $studentBelowWhenAggregated = Student::factory()->create();
    Enrollment::factory()->create([
        'sisid' => $studentBelowWhenAggregated->sisid,
        'unt_taken' => 100,
        'unt_earned' => 40,
    ]);
    Enrollment::factory()->create([
        'sisid' => $studentBelowWhenAggregated->sisid,
        'unt_taken' => 100,
        'unt_earned' => 10,
    ]);

    $studentAboveWhenAggregated = Student::factory()->create();
    Enrollment::factory()->create([
        'sisid' => $studentAboveWhenAggregated->sisid,
        'unt_taken' => 100,
        'unt_earned' => 50,
    ]);
    Enrollment::factory()->create([
        'sisid' => $studentAboveWhenAggregated->sisid,
        'unt_taken' => 100,
        'unt_earned' => 70,
    ]);

    app(GenerateStudentAlertsView::class)->execute();

    assertDatabaseHas('student_alerts', [
        'sisid' => $studentBelowWhenAggregated->sisid,
        'alert_configuration_id' => $alertConfig->id,
    ]);

    expect(StudentAlert::where('sisid', $studentAboveWhenAggregated->sisid)->exists())->toBeFalse();
});

it('can exclude soft-deleted enrollments when calculating earned credit percentage (LowEarnedCreditPercentageHandler)', function (): void {
    $config = LowEarnedCreditPercentageAlertConfiguration::factory()->create([
        'minimum_earned_credit_percentage' => 60,
    ]);

    $alertConfig = AlertConfiguration::factory()
        ->state([
            'preset' => AlertPreset::LowEarnedCreditPercentage,
            'configuration_id' => $config->id,
            'configuration_type' => $config->getMorphClass(),
        ])
        ->enabled()
        ->create();

    $student = Student::factory()->create();
    Enrollment::factory()->create([
        'sisid' => $student->sisid,
        'unt_taken' => 100,
        'unt_earned' => 80,
    ]);
    Enrollment::factory()->create([
        'sisid' => $student->sisid,
        'unt_taken' => 100,
        'unt_earned' => 0,
        'deleted_at' => now(),
    ]);

    app(GenerateStudentAlertsView::class)->execute();

    expect(StudentAlert::where('sisid', $student->sisid)->exists())->toBeFalse();
});

describe('enrollment statuses', function (): void {
    /**
     * A student who earned 10 of 10 credits in an `Add` enrollment, and 0 of 10 in a second enrollment with the given status.
     */
    $createStudentWithSecondEnrollmentStatus = function (?string $status): Student {
        $student = Student::factory()->create();

        Enrollment::factory()->for($student, 'student')->create(['unt_taken' => 10, 'unt_earned' => 10, 'status' => 'Add']);
        Enrollment::factory()->for($student, 'student')->create(['unt_taken' => 10, 'unt_earned' => 0, 'status' => $status]);

        return $student;
    };

    $createLowEarnedCreditPercentageAlert = function (array $excludedEnrollmentStatuses): AlertConfiguration {
        $config = LowEarnedCreditPercentageAlertConfiguration::factory()->create([
            'minimum_earned_credit_percentage' => 60,
            'excluded_enrollment_statuses' => $excludedEnrollmentStatuses,
        ]);

        return AlertConfiguration::factory()
            ->state([
                'preset' => AlertPreset::LowEarnedCreditPercentage,
                'configuration_id' => $config->id,
                'configuration_type' => $config->getMorphClass(),
            ])
            ->enabled()
            ->create();
    };

    it('does not count enrollments in the excluded statuses, ignoring case (LowEarnedCreditPercentageHandler)', function () use ($createStudentWithSecondEnrollmentStatus, $createLowEarnedCreditPercentageAlert): void {
        EnrollmentStatusFeature::activate();

        $alertConfig = $createLowEarnedCreditPercentageAlert(['Dropped']);

        $studentWithExcludedEnrollment = $createStudentWithSecondEnrollmentStatus('DROPPED');
        $studentWithEnrollmentWithoutStatus = $createStudentWithSecondEnrollmentStatus(null);
        $studentWithOtherStatusEnrollment = $createStudentWithSecondEnrollmentStatus('Withdrawn');

        app(GenerateStudentAlertsView::class)->execute();

        expect(StudentAlert::where('sisid', $studentWithExcludedEnrollment->sisid)->exists())->toBeFalse();

        assertDatabaseHas('student_alerts', [
            'sisid' => $studentWithEnrollmentWithoutStatus->sisid,
            'alert_configuration_id' => $alertConfig->id,
        ]);

        assertDatabaseHas('student_alerts', [
            'sisid' => $studentWithOtherStatusEnrollment->sisid,
            'alert_configuration_id' => $alertConfig->id,
        ]);
    });

    it('counts enrollments in every status when none are excluded (LowEarnedCreditPercentageHandler)', function () use ($createStudentWithSecondEnrollmentStatus, $createLowEarnedCreditPercentageAlert): void {
        EnrollmentStatusFeature::activate();

        $alertConfig = $createLowEarnedCreditPercentageAlert([]);

        $student = $createStudentWithSecondEnrollmentStatus('Dropped');

        app(GenerateStudentAlertsView::class)->execute();

        assertDatabaseHas('student_alerts', [
            'sisid' => $student->sisid,
            'alert_configuration_id' => $alertConfig->id,
        ]);
    });

    it('counts enrollments in the excluded statuses when `EnrollmentStatusFeature` is inactive (LowEarnedCreditPercentageHandler)', function () use ($createStudentWithSecondEnrollmentStatus, $createLowEarnedCreditPercentageAlert): void {
        EnrollmentStatusFeature::deactivate();

        $alertConfig = $createLowEarnedCreditPercentageAlert(['Dropped']);

        $student = $createStudentWithSecondEnrollmentStatus('Dropped');

        app(GenerateStudentAlertsView::class)->execute();

        assertDatabaseHas('student_alerts', [
            'sisid' => $student->sisid,
            'alert_configuration_id' => $alertConfig->id,
        ]);
    });

    $createWithdrawalAlert = function (AlertPreset $preset, array $withdrawalEnrollmentStatuses): AlertConfiguration {
        $config = match ($preset) {
            AlertPreset::CourseWithdrawal => CourseWithdrawalAlertConfiguration::factory()->create(['withdrawal_enrollment_statuses' => $withdrawalEnrollmentStatuses]),
            AlertPreset::MultipleCourseWithdrawals => MultipleCourseWithdrawalsAlertConfiguration::factory()->create(['withdrawal_enrollment_statuses' => $withdrawalEnrollmentStatuses]),
            default => throw new InvalidArgumentException("[{$preset->value}] is not a withdrawal alert."),
        };

        return AlertConfiguration::factory()
            ->state([
                'preset' => $preset,
                'configuration_id' => $config->getKey(),
                'configuration_type' => $config->getMorphClass(),
            ])
            ->enabled()
            ->create();
    };

    $createStudentWithEnrollments = function (array ...$enrollments): Student {
        $student = Student::factory()->create();

        foreach ($enrollments as $enrollment) {
            Enrollment::factory()->for($student, 'student')->create($enrollment);
        }

        return $student;
    };

    it('counts enrollments with a W grade or in a withdrawal status, ignoring case, as withdrawals (CourseWithdrawalPresetHandler)', function () use ($createWithdrawalAlert, $createStudentWithEnrollments): void {
        $alertConfig = $createWithdrawalAlert(AlertPreset::CourseWithdrawal, ['Withdrawn']);

        $studentWithWithdrawalStatus = $createStudentWithEnrollments(['crse_grade_off' => null, 'status' => 'WITHDRAWN']);
        $studentWithWithdrawalGrade = $createStudentWithEnrollments(['crse_grade_off' => 'W', 'status' => null]);
        $studentWithOtherStatus = $createStudentWithEnrollments(['crse_grade_off' => 'A', 'status' => 'Dropped']);

        app(GenerateStudentAlertsView::class)->execute();

        assertDatabaseHas('student_alerts', [
            'sisid' => $studentWithWithdrawalStatus->sisid,
            'alert_configuration_id' => $alertConfig->id,
        ]);

        assertDatabaseHas('student_alerts', [
            'sisid' => $studentWithWithdrawalGrade->sisid,
            'alert_configuration_id' => $alertConfig->id,
        ]);

        expect(StudentAlert::where('sisid', $studentWithOtherStatus->sisid)->exists())->toBeFalse();
    });

    it('only counts enrollments with a W grade as withdrawals when no withdrawal statuses are selected (CourseWithdrawalPresetHandler)', function () use ($createWithdrawalAlert, $createStudentWithEnrollments): void {
        $createWithdrawalAlert(AlertPreset::CourseWithdrawal, []);

        $student = $createStudentWithEnrollments(['crse_grade_off' => null, 'status' => 'Withdrawn']);

        app(GenerateStudentAlertsView::class)->execute();

        expect(StudentAlert::where('sisid', $student->sisid)->exists())->toBeFalse();
    });

    it('only counts enrollments with a W grade as withdrawals when `EnrollmentStatusFeature` is inactive (CourseWithdrawalPresetHandler)', function () use ($createWithdrawalAlert, $createStudentWithEnrollments): void {
        EnrollmentStatusFeature::deactivate();

        $createWithdrawalAlert(AlertPreset::CourseWithdrawal, ['Withdrawn']);

        $student = $createStudentWithEnrollments(['crse_grade_off' => null, 'status' => 'Withdrawn']);

        app(GenerateStudentAlertsView::class)->execute();

        expect(StudentAlert::where('sisid', $student->sisid)->exists())->toBeFalse();
    });

    it('counts enrollments with a W grade and in a withdrawal status together (MultipleCourseWithdrawalsPresetHandler)', function () use ($createWithdrawalAlert, $createStudentWithEnrollments): void {
        $alertConfig = $createWithdrawalAlert(AlertPreset::MultipleCourseWithdrawals, ['withdrawn']);

        $studentWithTwoWithdrawals = $createStudentWithEnrollments(
            ['crse_grade_off' => 'W', 'status' => null],
            ['crse_grade_off' => null, 'status' => 'Withdrawn'],
        );
        $studentWithOneWithdrawal = $createStudentWithEnrollments(
            ['crse_grade_off' => null, 'status' => 'Withdrawn'],
            ['crse_grade_off' => 'A', 'status' => 'Add'],
        );

        app(GenerateStudentAlertsView::class)->execute();

        assertDatabaseHas('student_alerts', [
            'sisid' => $studentWithTwoWithdrawals->sisid,
            'alert_configuration_id' => $alertConfig->id,
        ]);

        expect(StudentAlert::where('sisid', $studentWithOneWithdrawal->sisid)->exists())->toBeFalse();
    });

    it('only counts enrollments with a W grade as withdrawals when no withdrawal statuses are selected (MultipleCourseWithdrawalsPresetHandler)', function () use ($createWithdrawalAlert, $createStudentWithEnrollments): void {
        $createWithdrawalAlert(AlertPreset::MultipleCourseWithdrawals, []);

        $student = $createStudentWithEnrollments(
            ['crse_grade_off' => 'W', 'status' => null],
            ['crse_grade_off' => null, 'status' => 'Withdrawn'],
        );

        app(GenerateStudentAlertsView::class)->execute();

        expect(StudentAlert::where('sisid', $student->sisid)->exists())->toBeFalse();
    });
});

describe('unfinished course enrollments', function (): void {
    $createLowEarnedCreditPercentageAlert = function (bool $excludeUnfinishedCourseEnrollments): AlertConfiguration {
        $config = LowEarnedCreditPercentageAlertConfiguration::factory()
            ->when($excludeUnfinishedCourseEnrollments, fn (LowEarnedCreditPercentageAlertConfigurationFactory $factory): LowEarnedCreditPercentageAlertConfigurationFactory => $factory->excludingUnfinishedCourseEnrollments())
            ->create(['minimum_earned_credit_percentage' => 60]);

        return AlertConfiguration::factory()
            ->state([
                'preset' => AlertPreset::LowEarnedCreditPercentage,
                'configuration_id' => $config->id,
                'configuration_type' => $config->getMorphClass(),
            ])
            ->enabled()
            ->create();
    };

    /**
     * A student who earned 10 of 10 credits in a finished enrollment, and 0 of 10 in a second enrollment with the given attributes.
     *
     * At a 60% threshold, they are only flagged when the second enrollment is counted.
     */
    $createStudentWithSecondEnrollment = function (array $attributes): Student {
        $student = Student::factory()->create();

        $withoutTermOrDates = ['sis_term_id' => null, 'semester_name' => null, 'start_date' => null, 'end_date' => null];

        Enrollment::factory()->for($student, 'student')->create([...$withoutTermOrDates, 'unt_taken' => 10, 'unt_earned' => 10, 'end_date' => now()->subYear()]);
        Enrollment::factory()->for($student, 'student')->create([...$withoutTermOrDates, 'unt_taken' => 10, 'unt_earned' => 0, ...$attributes]);

        return $student;
    };

    // Today's date in the database, which the alert compares end dates with.
    $getToday = fn (): CarbonImmutable => CarbonImmutable::parse(DB::scalar('select current_date'));

    $getFlaggedSisids = fn (AlertConfiguration $alertConfig): array => StudentAlert::query()
        ->where('alert_configuration_id', $alertConfig->getKey())
        ->pluck('sisid')
        ->all();

    it('does not count enrollments that have not ended, by their own end date, otherwise their term\'s (LowEarnedCreditPercentageHandler)', function () use ($createLowEarnedCreditPercentageAlert, $createStudentWithSecondEnrollment, $getToday, $getFlaggedSisids): void {
        $alertConfig = $createLowEarnedCreditPercentageAlert(true);

        $today = $getToday();

        $termEnded = Term::factory()->create(['end_date' => $today->subDay()]);
        $termEndingToday = Term::factory()->create(['end_date' => $today]);
        $termEndingLater = Term::factory()->create(['end_date' => $today->addMonth()]);

        $studentEndingToday = $createStudentWithSecondEnrollment(['end_date' => $today->setTime(12, 0)]);
        $studentEndingLater = $createStudentWithSecondEnrollment(['end_date' => $today->addMonth()]);
        $studentEnded = $createStudentWithSecondEnrollment(['end_date' => $today->subDay()->setTime(12, 0)]);
        $studentInTermEndingToday = $createStudentWithSecondEnrollment(['sis_term_id' => $termEndingToday->sis_term_id]);
        $studentInTermEnded = $createStudentWithSecondEnrollment(['sis_term_id' => $termEnded->sis_term_id]);
        $studentEndedInTermEndingLater = $createStudentWithSecondEnrollment(['sis_term_id' => $termEndingLater->sis_term_id, 'end_date' => $today->subDay()]);
        $studentEndingLaterInTermEnded = $createStudentWithSecondEnrollment(['sis_term_id' => $termEnded->sis_term_id, 'end_date' => $today->addMonth()]);

        app(GenerateStudentAlertsView::class)->execute();

        expect($getFlaggedSisids($alertConfig))->toEqualCanonicalizing([
            $studentEnded->sisid,
            $studentInTermEnded->sisid,
            $studentEndedInTermEndingLater->sisid,
        ]);
    });

    it('counts enrollments without an end date when unfinished enrollments are excluded (LowEarnedCreditPercentageHandler)', function () use ($createLowEarnedCreditPercentageAlert, $createStudentWithSecondEnrollment, $getFlaggedSisids): void {
        $alertConfig = $createLowEarnedCreditPercentageAlert(true);

        $termWithoutEndDate = Term::factory()->create(['end_date' => null]);

        $studentWithoutMatchedTerm = $createStudentWithSecondEnrollment(['semester_name' => 'Unmatched']);
        $studentInTermWithoutEndDate = $createStudentWithSecondEnrollment(['sis_term_id' => $termWithoutEndDate->sis_term_id]);

        app(GenerateStudentAlertsView::class)->execute();

        expect($getFlaggedSisids($alertConfig))->toEqualCanonicalizing([
            $studentWithoutMatchedTerm->sisid,
            $studentInTermWithoutEndDate->sisid,
        ]);
    });

    it('counts unfinished enrollments when they are not excluded (LowEarnedCreditPercentageHandler)', function () use ($createLowEarnedCreditPercentageAlert, $createStudentWithSecondEnrollment, $getToday, $getFlaggedSisids): void {
        $alertConfig = $createLowEarnedCreditPercentageAlert(false);

        $student = $createStudentWithSecondEnrollment(['end_date' => $getToday()->addMonth()]);

        app(GenerateStudentAlertsView::class)->execute();

        expect($getFlaggedSisids($alertConfig))->toBe([$student->sisid]);
    });

    it('counts unfinished enrollments when `ExcludeUnfinishedCourseEnrollmentsFeature` is inactive (LowEarnedCreditPercentageHandler)', function () use ($createLowEarnedCreditPercentageAlert, $createStudentWithSecondEnrollment, $getToday, $getFlaggedSisids): void {
        ExcludeUnfinishedCourseEnrollmentsFeature::deactivate();

        $alertConfig = $createLowEarnedCreditPercentageAlert(true);

        $student = $createStudentWithSecondEnrollment(['end_date' => $getToday()->addMonth()]);

        app(GenerateStudentAlertsView::class)->execute();

        expect($getFlaggedSisids($alertConfig))->toBe([$student->sisid]);
    });

    it('compares end dates with the database\'s date when the view is read, not the application\'s date when it is generated (LowEarnedCreditPercentageHandler)', function () use ($createLowEarnedCreditPercentageAlert, $createStudentWithSecondEnrollment, $getToday, $getFlaggedSisids): void {
        $alertConfig = $createLowEarnedCreditPercentageAlert(true);

        $today = $getToday();

        $studentEndingTomorrow = $createStudentWithSecondEnrollment(['end_date' => $today->addDay()]);
        $studentEnded = $createStudentWithSecondEnrollment(['end_date' => $today->subDay()]);

        travelTo($today->addYear());

        app(GenerateStudentAlertsView::class)->execute();

        expect($getFlaggedSisids($alertConfig))->toBe([$studentEnded->sisid]);
    });
});
