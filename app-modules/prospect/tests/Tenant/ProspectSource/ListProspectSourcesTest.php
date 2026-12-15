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

use AdvisingApp\Prospect\Filament\Resources\ProspectSources\Pages\ListProspectSources;
use AdvisingApp\Prospect\Filament\Resources\ProspectSources\ProspectSourceResource;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\Prospect\Models\ProspectSource;
use App\Models\User;
use Filament\Actions\DeleteBulkAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Tests\asSuperAdmin;
use function Tests\setProspectManagementEnabled;

test('The correct details are displayed on the ListProspectSources page', function (): void {
    $prospectSources = ProspectSource::factory()
        // TODO: Fix this once Prospect factory is created
        ->count(10)
        ->create();

    asSuperAdmin();

    $component = Livewire::test(ListProspectSources::class)
        ->set('tableRecordsPerPage', 10);

    $component
        ->assertSuccessful()
        ->assertCanSeeTableRecords($prospectSources)
        ->assertCountTableRecords(10)
        ->assertTableColumnExists('prospects_count');

    $prospectSources->each(
        fn (ProspectSource $prospectSource) => $component
            ->assertTableColumnStateSet(
                'id',
                $prospectSource->id,
                $prospectSource
            )
            ->assertTableColumnStateSet(
                'name',
                $prospectSource->name,
                $prospectSource
            )
    );
});

// TODO: Sorting and Searching tests

// Permission Tests

test('ListProspectSources is gated with proper access control', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    actingAs($user)
        ->get(
            ProspectSourceResource::getUrl('index')
        )->assertForbidden();

    $user->givePermissionTo('settings.view-any');

    actingAs($user)
        ->get(
            ProspectSourceResource::getUrl('index')
        )->assertSuccessful();
});

test('the delete bulk action is gated by the delete permission', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    Livewire::test(ListProspectSources::class)
        ->assertOk()
        ->assertTableBulkActionHidden(DeleteBulkAction::class);

    $user->givePermissionTo('settings.*.delete');

    Livewire::test(ListProspectSources::class)
        ->assertOk()
        ->assertTableBulkActionVisible(DeleteBulkAction::class);
});

describe('authorization', function (): void {
    it('denies access to the list page while Prospect Management is disabled', function (): void {
        asSuperAdmin();

        get(ProspectSourceResource::getUrl('index'))->assertSuccessful();

        setProspectManagementEnabled(false);

        get(ProspectSourceResource::getUrl('index'))->assertForbidden();
    });
});
