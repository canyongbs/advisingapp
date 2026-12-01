<?php

use AdvisingApp\Organization\Models\OrganizationType;

it('makes every other organization type not the default when one is saved as the default', function (): void {
    $previousDefault = OrganizationType::factory()->create(['is_default' => true]);

    $organizationType = OrganizationType::factory()->create(['is_default' => true]);

    expect($previousDefault->refresh()->is_default)->toBeFalse()
        ->and($organizationType->refresh()->is_default)->toBeTrue();
});

it('keeps the current default when another organization type is saved without being the default', function (): void {
    $currentDefault = OrganizationType::factory()->create(['is_default' => true]);

    OrganizationType::factory()->create(['is_default' => false]);

    expect($currentDefault->refresh()->is_default)->toBeTrue();
});
