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

namespace AdvisingApp\Alert\Configurations;

use AdvisingApp\Alert\Contracts\AlertPresetConfiguration;
use AdvisingApp\Alert\Database\Factories\Configurations\LowEarnedCreditPercentageAlertConfigurationFactory;
use AdvisingApp\Alert\Models\AlertConfiguration;
use AdvisingApp\Audit\Models\Concerns\Auditable as AuditableTrait;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @mixin IdeHelperLowEarnedCreditPercentageAlertConfiguration
 */
class LowEarnedCreditPercentageAlertConfiguration extends Model implements AlertPresetConfiguration, Auditable
{
    use HasVersion4Uuids;
    use UsesTenantConnection;
    use AuditableTrait;

    /** @use HasFactory<LowEarnedCreditPercentageAlertConfigurationFactory> */
    use HasFactory;

    protected $fillable = [
        'minimum_earned_credit_percentage',
        'excluded_enrollment_statuses',
        'exclude_unfinished_course_enrollments',
    ];

    protected $casts = [
        'minimum_earned_credit_percentage' => 'integer',
        'excluded_enrollment_statuses' => 'array',
        'exclude_unfinished_course_enrollments' => 'boolean',
    ];

    /**
     * @return MorphOne<AlertConfiguration, $this>
     */
    public function alertConfiguration(): MorphOne
    {
        return $this->morphOne(AlertConfiguration::class, 'configuration');
    }
}
