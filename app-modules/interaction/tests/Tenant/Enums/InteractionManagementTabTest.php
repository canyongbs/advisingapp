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

use AdvisingApp\Interaction\Enums\InteractionManagementTab;
use AdvisingApp\Interaction\Settings\InteractionManagementSettings;

it('maps each tab to its enabled setting', function (InteractionManagementTab $tab, string $settingName): void {
    expect($tab->getEnabledSettingName())->toBe($settingName)
        ->and(property_exists(InteractionManagementSettings::class, $settingName))->toBeTrue();
})->with([
    'initiatives' => [InteractionManagementTab::Initiatives, 'is_initiative_enabled'],
    'drivers' => [InteractionManagementTab::Drivers, 'is_driver_enabled'],
    'outcomes' => [InteractionManagementTab::Outcomes, 'is_outcome_enabled'],
    'relations' => [InteractionManagementTab::Relations, 'is_relation_enabled'],
    'statuses' => [InteractionManagementTab::Statuses, 'is_status_enabled'],
    'types' => [InteractionManagementTab::Types, 'is_type_enabled'],
]);

it('maps each tab to its required setting', function (InteractionManagementTab $tab, string $settingName): void {
    expect($tab->getRequiredSettingName())->toBe($settingName)
        ->and(property_exists(InteractionManagementSettings::class, $settingName))->toBeTrue();
})->with([
    'initiatives' => [InteractionManagementTab::Initiatives, 'is_initiative_required'],
    'drivers' => [InteractionManagementTab::Drivers, 'is_driver_required'],
    'outcomes' => [InteractionManagementTab::Outcomes, 'is_outcome_required'],
    'relations' => [InteractionManagementTab::Relations, 'is_relation_required'],
    'statuses' => [InteractionManagementTab::Statuses, 'is_status_required'],
    'types' => [InteractionManagementTab::Types, 'is_type_required'],
]);
