<?php

use AdvisingApp\Organization\Filament\Tables\SelectableOrganizationsTable;
use AdvisingApp\Organization\Models\Organization;
use Filament\Forms\Components\TableSelect\Livewire\TableSelectLivewireComponent;
use Filament\Tables\Table;

it('does not offer archived organizations', function (): void {
    $organization = Organization::factory()->create();
    $archivedOrganization = Organization::factory()->create(['archived_at' => now()]);

    $organizationIds = SelectableOrganizationsTable::configure(Table::make(new TableSelectLivewireComponent()))
        ->getQuery()
        ->pluck('id');

    expect($organizationIds)->toContain($organization->getKey())
        ->not->toContain($archivedOrganization->getKey());
});

it('offers the selected organization even when it is archived', function (): void {
    $selectedOrganization = Organization::factory()->create(['archived_at' => now()]);
    $otherArchivedOrganization = Organization::factory()->create(['archived_at' => now()]);

    $organizationIds = SelectableOrganizationsTable::configure(
        Table::make(new TableSelectLivewireComponent())->arguments(['selectedOrganizationId' => $selectedOrganization->getKey()])
    )
        ->getQuery()
        ->pluck('id');

    expect($organizationIds)->toContain($selectedOrganization->getKey())
        ->not->toContain($otherArchivedOrganization->getKey());
});
