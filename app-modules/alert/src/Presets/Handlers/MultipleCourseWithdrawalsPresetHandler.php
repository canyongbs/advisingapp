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

use AdvisingApp\Alert\Configurations\MultipleCourseWithdrawalsAlertConfiguration;
use AdvisingApp\Alert\Contracts\AlertPresetConfiguration;
use AdvisingApp\Alert\Filament\Forms\Components\EnrollmentStatusesSelect;
use AdvisingApp\Alert\Presets\Handlers\Concerns\QueriesEnrollmentStatuses;
use AdvisingApp\Alert\Presets\Handlers\Contracts\AlertPresetHandler;
use App\Features\EnrollmentStatusFeature;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class MultipleCourseWithdrawalsPresetHandler implements AlertPresetHandler
{
    use QueriesEnrollmentStatuses;

    public function getName(): string
    {
        return 'Multiple Course Withdrawals';
    }

    public function getDescription(): string
    {
        return 'This alert is turned on when a student has withdrawn from two or more courses across their enrollment history. It is intended to highlight students who repeatedly withdraw from courses and may be at higher risk of delayed completion or stop-out.';
    }

    public function configurationForm(): array
    {
        return [
            EnrollmentStatusesSelect::make('withdrawal_enrollment_statuses')
                ->label('Withdrawal Enrollment Statuses')
                ->helperText('Enrollments in these statuses count as withdrawals, as well as enrollments with a W grade. Statuses are matched ignoring case.'),
        ];
    }

    public function getConfigurationModel(): ?string
    {
        return MultipleCourseWithdrawalsAlertConfiguration::class;
    }

    public function getStudentAlertQuery(?AlertPresetConfiguration $configuration): Builder
    {
        $withdrawalEnrollmentStatuses = ($configuration instanceof MultipleCourseWithdrawalsAlertConfiguration) && EnrollmentStatusFeature::active()
            ? $this->toComparableEnrollmentStatuses($configuration->withdrawal_enrollment_statuses)
            : [];

        return $this->whereWithdrawn(DB::table('enrollments')->select('sisid'), $withdrawalEnrollmentStatuses)
            ->whereNull('deleted_at')
            ->groupBy('sisid')
            ->havingRaw('COUNT(*) > 1');
    }
}
