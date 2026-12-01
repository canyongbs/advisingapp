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

namespace AdvisingApp\Alert\Providers;

use AdvisingApp\Alert\AlertPlugin;
use AdvisingApp\Alert\Configurations\AdultLearnerAlertConfiguration;
use AdvisingApp\Alert\Configurations\CourseWithdrawalAlertConfiguration;
use AdvisingApp\Alert\Configurations\LowEarnedCreditPercentageAlertConfiguration;
use AdvisingApp\Alert\Configurations\MultipleCourseWithdrawalsAlertConfiguration;
use AdvisingApp\Alert\Configurations\NewStudentAlertConfiguration;
use AdvisingApp\Alert\Models\AlertConfiguration;
use Filament\Panel;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AlertServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Panel::configureUsing(function (Panel $panel): void {
            if ($panel->getId() !== 'admin') {
                return;
            }

            $panel->plugin(new AlertPlugin());
        });
    }

    public function boot(): void
    {
        Relation::morphMap([
            'alert_configuration' => AlertConfiguration::class,
            'adult_learner_alert_configuration' => AdultLearnerAlertConfiguration::class,
            'new_student_alert_configuration' => NewStudentAlertConfiguration::class,
            'low_earned_credit_percentage_alert_configuration' => LowEarnedCreditPercentageAlertConfiguration::class,
            'course_withdrawal_alert_configuration' => CourseWithdrawalAlertConfiguration::class,
            'multiple_course_withdrawals_alert_configuration' => MultipleCourseWithdrawalsAlertConfiguration::class,
        ]);
    }
}
