<?php

use AdvisingApp\Organization\Filament\Resources\Organizations\OrganizationResource;
use AdvisingApp\Prospect\Models\Prospect;
use App\Features\OrganizationFeature;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Tests\asSuperAdmin;

beforeEach(function (): void {
    // The flag has no activation migration yet, so it is inactive in tests.
    OrganizationFeature::activate();
});

it('can render the create organization page', function (): void {
    asSuperAdmin();

    get(OrganizationResource::getUrl('create'))
        ->assertSuccessful();
});

it('denies access to the create page without the `organization.create` permission', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo('organization.view-any');

    actingAs($user)
        ->get(OrganizationResource::getUrl('create'))
        ->assertForbidden();
});
