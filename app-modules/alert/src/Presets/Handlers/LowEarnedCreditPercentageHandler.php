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

namespace AdvisingApp\Alert\Presets\Handlers;

use AdvisingApp\Alert\Configurations\LowEarnedCreditPercentageAlertConfiguration;
use AdvisingApp\Alert\Contracts\AlertPresetConfiguration;
use AdvisingApp\Alert\Filament\Forms\Components\EnrollmentStatusesSelect;
use AdvisingApp\Alert\Presets\Handlers\Concerns\QueriesEnrollmentStatuses;
use AdvisingApp\Alert\Presets\Handlers\Contracts\AlertPresetHandler;
use AdvisingApp\StudentDataModel\Models\Enrollment;
use AdvisingApp\StudentDataModel\Models\Scopes\JoinMatchedTerm;
use App\Features\EnrollmentStatusFeature;
use App\Features\ExcludeUnfinishedCourseEnrollmentsFeature;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class LowEarnedCreditPercentageHandler implements AlertPresetHandler
{
    use QueriesEnrollmentStatuses;

    public function getName(): string
    {
        return 'Low Earned Credit Percentage';
    }

    public function getDescription(): string
    {
        return 'This alert is turned on to track students whose percentage of earned credits compared to attempted credits falls below the configured threshold. A low earned credit percentage may indicate repeated course withdrawals, failures, or incomplete coursework, which can delay academic progress and impact retention. This alert is intended to help staff proactively identify students who may need academic support, advising intervention, or enrollment guidance.';
    }

    public function configurationForm(): array
    {
        return [
            TextInput::make('minimum_earned_credit_percentage')
                ->label('Minimum Earned Credit Percentage')
                ->numeric()
                ->minValue(0)
                ->maxValue(100)
                ->prefix('%')
                ->helperText('Students whose earned credit percentage falls below this value will trigger this alert.'),
            EnrollmentStatusesSelect::make('excluded_enrollment_statuses')
                ->label('Exclude Enrollment Statuses')
                ->helperText('Enrollments in these statuses are not counted towards credits taken or earned. Statuses are matched ignoring case, and enrollments without a status are always counted.'),
            Toggle::make('exclude_unfinished_course_enrollments')
                ->label('Exclude Unfinished Course Enrollments')
                ->inline(false)
                ->helperText('Enrollments that have not ended yet are not counted towards credits taken or earned. An enrollment ends on its own end date, otherwise its term\'s end date. Enrollments without an end date are always counted.')
                ->visible(fn (): bool => ExcludeUnfinishedCourseEnrollmentsFeature::active())
                ->columnSpanFull(),
        ];
    }

    public function getConfigurationModel(): ?string
    {
        return LowEarnedCreditPercentageAlertConfiguration::class;
    }

    public function getStudentAlertQuery(?AlertPresetConfiguration $configuration): Builder
    {
        $minimumEarnedCreditPercentage = $configuration->minimum_earned_credit_percentage ?? 1;

        $excludedEnrollmentStatuses = ($configuration instanceof LowEarnedCreditPercentageAlertConfiguration) && EnrollmentStatusFeature::active()
            ? $this->toComparableEnrollmentStatuses($configuration->excluded_enrollment_statuses)
            : [];

        $excludeUnfinishedCourseEnrollments = ($configuration instanceof LowEarnedCreditPercentageAlertConfiguration)
            && ExcludeUnfinishedCourseEnrollmentsFeature::active()
            && $configuration->exclude_unfinished_course_enrollments;

        return Enrollment::query()
            ->select('enrollments.sisid')
            ->when(
                filled($excludedEnrollmentStatuses),
                fn (EloquentBuilder $query): EloquentBuilder => $query->where(fn (EloquentBuilder $query): EloquentBuilder => $query
                    ->whereNull('enrollments.status')
                    ->orWhereNotIn(DB::raw('LOWER(enrollments.status)'), $excludedEnrollmentStatuses)),
            )
            // An enrollment ends on its own end date, otherwise its matched term's. Today's date is read by the `student_alerts` view
            // whenever it is queried, as `CURRENT_DATE`, rather than fixed when the view is generated.
            ->when(
                $excludeUnfinishedCourseEnrollments,
                fn (EloquentBuilder $query): EloquentBuilder => $query
                    ->tap(new JoinMatchedTerm(includeUnmatched: true))
                    ->where(fn (EloquentBuilder $query): EloquentBuilder => $query
                        ->whereRaw('COALESCE(enrollments.end_date::date, terms.end_date) IS NULL')
                        ->orWhereRaw('COALESCE(enrollments.end_date::date, terms.end_date) < CURRENT_DATE')),
            )
            ->groupBy('enrollments.sisid')
            ->havingRaw(
                'SUM(enrollments.unt_taken) > 0
     AND SUM(enrollments.unt_earned) * 100 < ? * SUM(enrollments.unt_taken)',
                [$minimumEarnedCreditPercentage]
            )
            ->toBase();
    }
}
