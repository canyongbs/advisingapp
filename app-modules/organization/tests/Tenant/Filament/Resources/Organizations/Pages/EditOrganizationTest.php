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

use AdvisingApp\Organization\Filament\Resources\Organizations\OrganizationResource;
use AdvisingApp\Organization\Filament\Resources\Organizations\Pages\EditOrganization;
use AdvisingApp\Organization\Models\Organization;
use AdvisingApp\Prospect\Models\Prospect;
use App\Features\OrganizationFeature;
use App\Models\User;
use CanyonGBS\Common\Filament\Actions\ArchiveAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Tests\asSuperAdmin;

beforeEach(function (): void {
    // The flag has no activation migration yet, so it is inactive in tests.
    OrganizationFeature::activate();
});

it('can render the edit organization page', function (): void {
    asSuperAdmin();

    $organization = Organization::factory()->create();

    get(OrganizationResource::getUrl('edit', ['record' => $organization]))
        ->assertSuccessful();
});

it('can archive an organization', function (): void {
    asSuperAdmin();

    $organization = Organization::factory()->create();

    Livewire::test(EditOrganization::class, ['record' => $organization->getRouteKey()])
        ->callAction(ArchiveAction::class)
        ->assertRedirect(OrganizationResource::getUrl('index'));

    expect($organization->refresh()->isArchived())->toBeTrue();
});

it('keeps the organization of its prospects when archived', function (): void {
    asSuperAdmin();

    $organization = Organization::factory()->create();
    $prospect = Prospect::factory()->for($organization)->create();

    Livewire::test(EditOrganization::class, ['record' => $organization->getRouteKey()])
        ->callAction(ArchiveAction::class);

    expect($prospect->refresh()->organization_id)->toBe($organization->getKey());
});

describe('authorization', function (): void {
    it('denies access to the edit page without the `organization.*.update` permission', function (): void {
        $user = User::factory()->licensed(Prospect::getLicenseType())->create();
        $user->givePermissionTo(['organization.view-any', 'organization.*.view']);

        $organization = Organization::factory()->create();

        actingAs($user)
            ->get(OrganizationResource::getUrl('edit', ['record' => $organization]))
            ->assertForbidden();
    });

    it('hides the `Archive` action without the `organization.*.delete` permission', function (): void {
        $user = User::factory()->licensed(Prospect::getLicenseType())->create();
        $user->givePermissionTo(['organization.view-any', 'organization.*.view', 'organization.*.update']);

        actingAs($user);

        $organization = Organization::factory()->create();

        Livewire::test(EditOrganization::class, ['record' => $organization->getRouteKey()])
            ->assertActionHidden(ArchiveAction::class);
    });
});
