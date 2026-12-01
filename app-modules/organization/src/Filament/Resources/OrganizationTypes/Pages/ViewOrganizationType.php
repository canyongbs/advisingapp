<?php

namespace AdvisingApp\Organization\Filament\Resources\OrganizationTypes\Pages;

use AdvisingApp\Organization\Filament\Resources\OrganizationTypes\OrganizationTypeResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewOrganizationType extends ViewRecord
{
    protected static string $resource = OrganizationTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
