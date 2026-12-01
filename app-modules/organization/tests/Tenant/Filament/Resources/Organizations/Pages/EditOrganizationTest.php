<?php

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
