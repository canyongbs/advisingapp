<?php

namespace AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\Pages;

use AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\OrganizationIndustryResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewOrganizationIndustry extends ViewRecord
{
    protected static string $resource = OrganizationIndustryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
