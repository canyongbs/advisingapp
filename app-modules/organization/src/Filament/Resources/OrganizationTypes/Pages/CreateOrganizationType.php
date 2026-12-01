<?php

namespace AdvisingApp\Organization\Filament\Resources\OrganizationTypes\Pages;

use AdvisingApp\Organization\Filament\Resources\OrganizationTypes\OrganizationTypeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateOrganizationType extends CreateRecord
{
    protected static string $resource = OrganizationTypeResource::class;
}
