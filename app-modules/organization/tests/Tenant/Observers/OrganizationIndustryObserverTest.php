<?php

use AdvisingApp\Organization\Models\OrganizationIndustry;

it('makes every other organization industry not the default when one is saved as the default', function (): void {
    $previousDefault = OrganizationIndustry::factory()->create(['is_default' => true]);

    $organizationIndustry = OrganizationIndustry::factory()->create(['is_default' => true]);

    expect($previousDefault->refresh()->is_default)->toBeFalse()
        ->and($organizationIndustry->refresh()->is_default)->toBeTrue();
});

it('keeps the current default when another organization industry is saved without being the default', function (): void {
    $currentDefault = OrganizationIndustry::factory()->create(['is_default' => true]);

    OrganizationIndustry::factory()->create(['is_default' => false]);

    expect($currentDefault->refresh()->is_default)->toBeTrue();
});
