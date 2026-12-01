<?php

namespace AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\Pages;

use AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\OrganizationIndustryResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditOrganizationIndustry extends EditRecord
{
    protected static string $resource = OrganizationIndustryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
