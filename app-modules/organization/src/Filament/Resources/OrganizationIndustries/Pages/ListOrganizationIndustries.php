<?php

namespace AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\Pages;

use AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\OrganizationIndustryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListOrganizationIndustries extends ListRecords
{
    protected static string $resource = OrganizationIndustryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
