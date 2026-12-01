<?php

use AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\OrganizationIndustryResource;
use AdvisingApp\Organization\Models\OrganizationIndustry;
use AdvisingApp\Prospect\Models\Prospect;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Tests\asSuperAdmin;

it('can render the view organization industry page', function (): void {
    asSuperAdmin();

    $organizationIndustry = OrganizationIndustry::factory()->create();

    get(OrganizationIndustryResource::getUrl('view', ['record' => $organizationIndustry]))
        ->assertSuccessful();
});

it('denies access to the view page without the `settings.*.view` permission', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo('settings.view-any');

    $organizationIndustry = OrganizationIndustry::factory()->create();

    actingAs($user)
        ->get(OrganizationIndustryResource::getUrl('view', ['record' => $organizationIndustry]))
        ->assertForbidden();
});
