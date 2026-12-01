<?php

use AdvisingApp\Organization\Filament\Support\OrganizationArchivedName;
use AdvisingApp\Organization\Models\Organization;
use Illuminate\Contracts\View\View;

it('returns the name unchanged for an organization that is not archived', function (): void {
    $organization = Organization::factory()->create();

    expect(OrganizationArchivedName::format($organization, 'Acme Industries'))->toBe('Acme Industries');
});

it('returns the archived name view for an archived organization', function (): void {
    $organization = Organization::factory()->create(['archived_at' => now()]);

    $formattedName = OrganizationArchivedName::format($organization, 'Acme Industries');

    expect($formattedName)->toBeInstanceOf(View::class);

    assert($formattedName instanceof View);

    expect($formattedName->name())->toBe('organization::filament.archived-name')
        ->and($formattedName->getData())->toBe(['name' => 'Acme Industries']);
});
