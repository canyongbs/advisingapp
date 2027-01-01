<?php

/*
<COPYRIGHT>

    Copyright © 2016-2027, Canyon GBS Inc. All rights reserved.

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

use CanyonGBS\Common\Database\Migrations\Concerns\CanModifyPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tpetry\PostgresqlEnhanced\Schema\Blueprint;
use Tpetry\PostgresqlEnhanced\Support\Facades\Schema;

return new class () extends Migration {
    use CanModifyPermissions;

    /**
     * @var array<string, string> $permissions
     */
    private array $permissions = [
        'calendar.view-any' => 'Calendar',
        'calendar.create' => 'Calendar',
        'calendar.*.view' => 'Calendar',
        'calendar.*.update' => 'Calendar',
        'calendar.*.delete' => 'Calendar',
        'calendar.*.restore' => 'Calendar',
        'calendar.*.force-delete' => 'Calendar',
        'case_history.view-any' => 'Case History',
        'case_history.create' => 'Case History',
        'case_history.*.view' => 'Case History',
        'case_history.*.update' => 'Case History',
        'case_history.*.delete' => 'Case History',
        'case_history.*.restore' => 'Case History',
        'case_history.*.force-delete' => 'Case History',
        'change_request.view-any' => 'Change Request',
        'change_request.create' => 'Change Request',
        'change_request.*.view' => 'Change Request',
        'change_request.*.update' => 'Change Request',
        'change_request.*.delete' => 'Change Request',
        'change_request.*.restore' => 'Change Request',
        'change_request.*.force-delete' => 'Change Request',
        'change_request_response.view-any' => 'Change Request Response',
        'change_request_response.create' => 'Change Request Response',
        'change_request_response.*.view' => 'Change Request Response',
        'change_request_response.*.update' => 'Change Request Response',
        'change_request_response.*.delete' => 'Change Request Response',
        'change_request_response.*.restore' => 'Change Request Response',
        'change_request_response.*.force-delete' => 'Change Request Response',
        'engagement_batch.view-any' => 'Engagement Batch',
        'engagement_batch.create' => 'Engagement Batch',
        'engagement_batch.*.view' => 'Engagement Batch',
        'engagement_batch.*.update' => 'Engagement Batch',
        'engagement_batch.*.delete' => 'Engagement Batch',
        'engagement_batch.*.restore' => 'Engagement Batch',
        'engagement_batch.*.force-delete' => 'Engagement Batch',
        'event_registration_form.view-any' => 'Event Registration Form',
        'event_registration_form.create' => 'Event Registration Form',
        'event_registration_form.*.view' => 'Event Registration Form',
        'event_registration_form.*.update' => 'Event Registration Form',
        'event_registration_form.*.delete' => 'Event Registration Form',
        'event_registration_form.*.restore' => 'Event Registration Form',
        'event_registration_form.*.force-delete' => 'Event Registration Form',
        'interaction_campaign.view-any' => 'Interaction Campaign',
        'interaction_campaign.create' => 'Interaction Campaign',
        'interaction_campaign.*.view' => 'Interaction Campaign',
        'interaction_campaign.*.update' => 'Interaction Campaign',
        'interaction_campaign.*.delete' => 'Interaction Campaign',
        'interaction_campaign.*.restore' => 'Interaction Campaign',
        'interaction_campaign.*.force-delete' => 'Interaction Campaign',
    ];

    /**
     * @var array<string> $guards
     */
    private array $guards = [
        'web',
        'api',
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            Schema::drop('permission_system_user');

            foreach ($this->guards as $guard) {
                $this->deletePermissions(array_keys($this->permissions), $guard);
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            foreach ($this->guards as $guard) {
                $permissions = Arr::except($this->permissions, keys: DB::table('permissions')
                    ->where('guard_name', $guard)
                    ->pluck('name')
                    ->all());

                $this->createPermissions($permissions, $guard);
            }

            Schema::create('permission_system_user', function (Blueprint $table): void {
                $table->foreignUuid('system_user_id')->references('id')->on('system_users');
                $table->foreignUuid('permission_id')->references('id')->on('permissions');
                $table->timestamps();
            });
        });
    }
};
