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

use AdvisingApp\Prospect\Enums\SystemProspectClassification;
use AdvisingApp\Prospect\Filament\Resources\ProspectStatuses\Pages\ViewProspectStatus;
use AdvisingApp\Prospect\Filament\Resources\ProspectStatuses\ProspectStatusResource;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\Prospect\Models\ProspectStatus;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Tests\asSuperAdmin;
use function Tests\setStudentManagementEnabled;

test('The correct details are displayed on the ViewProspectStatus page', function (): void {
    $prospectStatus = ProspectStatus::factory()->create();

    $assertSeeText = [
        'Name',
        $prospectStatus->name,
        'Classification',
        $prospectStatus->classification->getLabel(),
        'Color',
    ];

    asSuperAdmin()
        ->get(
            ProspectStatusResource::getUrl('view', [
                'record' => $prospectStatus,
            ])
        )
        ->assertSuccessful()
        ->assertSeeTextInOrder($assertSeeText);
});

// Permission Tests

test('ViewProspectStatus is gated with proper access control', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    $prospectStatus = ProspectStatus::factory()->create();

    actingAs($user)
        ->get(
            ProspectStatusResource::getUrl('view', [
                'record' => $prospectStatus,
            ])
        )->assertForbidden();

    $user->givePermissionTo('settings.view-any');
    $user->givePermissionTo('settings.*.view');

    actingAs($user)
        ->get(
            ProspectStatusResource::getUrl('view', [
                'record' => $prospectStatus,
            ])
        )->assertSuccessful();
});

it('displays the edit action and not the lock when the prospect status is not system protected', function (): void {
    $prospectStatus = ProspectStatus::factory()->create();

    asSuperAdmin();

    Livewire::test(ViewProspectStatus::class, [
        'record' => $prospectStatus->getRouteKey(),
    ])
        ->assertDontSeeHtml('data-identifier="prospect_status_system_protected"')
        ->assertActionVisible('edit')
        ->assertActionEnabled('edit');
});

it('displays the lock icon rather than the edit action when the prospect status is system protected', function (): void {
    $prospectStatus = ProspectStatus::factory()->create([
        'is_system_protected' => true,
    ]);

    asSuperAdmin();

    Livewire::test(ViewProspectStatus::class, [
        'record' => $prospectStatus->getRouteKey(),
    ])
        ->assertSeeHtml('data-identifier="prospect_status_system_protected"')
        ->assertActionHidden('edit')
        ->assertActionDisabled('edit');
});

it('returns not found for a converted status while student management is disabled', function (): void {
    $converted = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::Converted]);

    asSuperAdmin();

    actingAs(auth()->user())
        ->get(ProspectStatusResource::getUrl('view', ['record' => $converted]))
        ->assertSuccessful();

    setStudentManagementEnabled(false);

    actingAs(auth()->user())
        ->get(ProspectStatusResource::getUrl('view', ['record' => $converted]))
        ->assertNotFound();
});
