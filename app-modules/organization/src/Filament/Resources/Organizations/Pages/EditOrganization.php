<?php

namespace AdvisingApp\Organization\Filament\Resources\Organizations\Pages;

use AdvisingApp\Organization\Filament\Resources\Organizations\OrganizationResource;
use CanyonGBS\Common\Filament\Actions\ArchiveAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditOrganization extends EditRecord
{
    protected static string $resource = OrganizationResource::class;

    protected static ?string $navigationLabel = 'Edit';

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            ArchiveAction::make(),
        ];
    }
}
