<?php

use AdvisingApp\Organization\Filament\Resources\OrganizationTypes\OrganizationTypeResource;
use AdvisingApp\Organization\Models\OrganizationType;
use AdvisingApp\Prospect\Models\Prospect;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Tests\asSuperAdmin;

it('can render the view organization type page', function (): void {
    asSuperAdmin();

    $organizationType = OrganizationType::factory()->create();

    get(OrganizationTypeResource::getUrl('view', ['record' => $organizationType]))
        ->assertSuccessful();
});

it('denies access to the view page without the `settings.*.view` permission', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo('settings.view-any');

    $organizationType = OrganizationType::factory()->create();

    actingAs($user)
        ->get(OrganizationTypeResource::getUrl('view', ['record' => $organizationType]))
        ->assertForbidden();
});
