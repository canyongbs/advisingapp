<?php

namespace AdvisingApp\Organization\Filament\Resources\OrganizationTypes\Pages;

use AdvisingApp\Organization\Filament\Resources\OrganizationTypes\OrganizationTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListOrganizationTypes extends ListRecords
{
    protected static string $resource = OrganizationTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
