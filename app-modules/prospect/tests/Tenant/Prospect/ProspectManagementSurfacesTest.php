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

use AdvisingApp\CareTeam\Filament\Resources\ProspectCareTeamRoles\ProspectCareTeamRoleResource;
use AdvisingApp\Interaction\Filament\Resources\Interactions\Pages\CreateInteraction;
use AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\OrganizationIndustryResource;
use AdvisingApp\Organization\Filament\Resources\Organizations\OrganizationResource;
use AdvisingApp\Organization\Filament\Resources\OrganizationTypes\OrganizationTypeResource;
use AdvisingApp\Prospect\Filament\Pages\ManageProspectConversionSettings;
use AdvisingApp\Prospect\Filament\Pages\RecruitmentCrmDashboard;
use AdvisingApp\Prospect\Filament\Resources\Prospects\ProspectResource;
use AdvisingApp\Prospect\Filament\Resources\ProspectSources\ProspectSourceResource;
use AdvisingApp\Prospect\Filament\Resources\ProspectStatuses\ProspectStatusResource;
use AdvisingApp\Prospect\Filament\Resources\ProspectTags\ProspectTagResource;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\Report\Filament\Pages\ProspectInteractionReport;
use AdvisingApp\Report\Filament\Pages\ProspectMessagesDetailReport;
use AdvisingApp\Report\Filament\Pages\ProspectMessagesOverviewReport;
use AdvisingApp\Report\Filament\Pages\ProspectTaskManagement;
use AdvisingApp\StudentDataModel\Models\Student;
use Filament\Forms\Components\MorphToSelect;
use Livewire\Livewire;

use function Tests\asSuperAdmin;
use function Tests\setProspectManagementEnabled;

it('hides prospect-only surfaces while Prospect Management is disabled', function (string $surface, string $check): void {
    asSuperAdmin();

    expect($surface::{$check}())->toBeTrue();

    setProspectManagementEnabled(false);

    expect($surface::{$check}())->toBeFalse();
})->with([
    'ProspectResource' => [ProspectResource::class, 'canAccess'],
    'ProspectStatusResource' => [ProspectStatusResource::class, 'canAccess'],
    'ProspectSourceResource' => [ProspectSourceResource::class, 'canAccess'],
    'ProspectTagResource' => [ProspectTagResource::class, 'canAccess'],
    'OrganizationResource' => [OrganizationResource::class, 'canAccess'],
    'OrganizationTypeResource' => [OrganizationTypeResource::class, 'canAccess'],
    'OrganizationIndustryResource' => [OrganizationIndustryResource::class, 'canAccess'],
    'ProspectCareTeamRoleResource' => [ProspectCareTeamRoleResource::class, 'canAccess'],
    'ManageProspectConversionSettings' => [ManageProspectConversionSettings::class, 'canAccess'],
    'RecruitmentCrmDashboard' => [RecruitmentCrmDashboard::class, 'shouldRegisterNavigation'],
    'ProspectInteractionReport' => [ProspectInteractionReport::class, 'canAccess'],
    'ProspectMessagesDetailReport' => [ProspectMessagesDetailReport::class, 'canAccess'],
    'ProspectMessagesOverviewReport' => [ProspectMessagesOverviewReport::class, 'canAccess'],
    'ProspectTaskManagement' => [ProspectTaskManagement::class, 'canAccess'],
]);

it('only offers students as an interaction relation while Prospect Management is disabled', function (): void {
    asSuperAdmin();

    $relationTypes = function (): array {
        $component = Livewire::test(CreateInteraction::class)->assertSuccessful()->instance();

        $select = collect($component->getSchema('form')->getFlatComponents(withHidden: true))
            ->first(fn (mixed $candidate): bool => $candidate instanceof MorphToSelect);

        assert($select instanceof MorphToSelect);

        return array_keys($select->getTypes());
    };

    expect($relationTypes())->toContain((new Prospect())->getMorphClass(), (new Student())->getMorphClass());

    setProspectManagementEnabled(false);

    expect($relationTypes())
        ->toContain((new Student())->getMorphClass())
        ->not->toContain((new Prospect())->getMorphClass());
});
