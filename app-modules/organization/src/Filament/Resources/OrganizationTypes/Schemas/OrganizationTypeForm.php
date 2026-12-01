<?php

namespace AdvisingApp\Organization\Filament\Resources\OrganizationTypes\Schemas;

use AdvisingApp\Organization\Models\OrganizationType;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class OrganizationTypeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns()
                    ->schema([
                        TextInput::make('name')
                            ->autofocus()
                            ->required()
                            ->string()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule): Unique => $rule->withoutTrashed()),
                        Toggle::make('is_default')
                            ->label('Default')
                            ->live()
                            ->hint(function (?OrganizationType $record, ?bool $state): ?string {
                                if ($record?->is_default || ! $state) {
                                    return null;
                                }

                                $currentDefault = OrganizationType::query()
                                    ->where('is_default', true)
                                    ->value('name');

                                if (blank($currentDefault)) {
                                    return null;
                                }

                                return "The current default organization type is '{$currentDefault}', you are replacing it.";
                            })
                            ->hintColor('danger')
                            ->columnStart(1),
                    ]),
            ]);
    }
}
