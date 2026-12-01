<?php

namespace AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OrganizationIndustryInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns()
                    ->schema([
                        TextEntry::make('name'),
                        IconEntry::make('is_default')
                            ->label('Default')
                            ->boolean(),
                    ]),
            ]);
    }
}
