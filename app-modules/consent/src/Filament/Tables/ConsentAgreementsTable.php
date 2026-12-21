<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Advising App® is licensed under the Elastic License 2.0. For more details,
    see https://github.com/canyongbs/advisingapp/blob/main/LICENSE.

    Notice:

    - You may not provide the software to third parties as a hosted or managed
      service, where the service provides users with access to any substantial set of
      the features or functionality of the software.
    - You may not move, change, disable, or circumvent the license key functionality
      in the software, and you may not remove or obscure any functionality in the
      software that is protected by the license key.
    - You may not alter, remove, or obscure any licensing, copyright, or other notices
      of the licensor in the software. Any use of the licensor’s trademarks is subject
      to applicable law.
    - Canyon GBS Inc. respects the intellectual property rights of others and expects the
      same in return. Canyon GBS® and Advising App® are registered trademarks of
      Canyon GBS Inc., and we are committed to enforcing and protecting our trademarks
      vigorously.
    - The software solution, including services, infrastructure, and code, is offered as a
      Software as a Service (SaaS) by Canyon GBS Inc.
    - Use of this software implies agreement to the license terms and conditions as stated
      in the Elastic License 2.0.

    For more information or inquiries please visit our website at
    https://www.canyongbs.com or contact us via email at legal@canyongbs.com.

</COPYRIGHT>
*/

namespace AdvisingApp\Consent\Filament\Tables;

use AdvisingApp\Consent\Enums\ConsentAgreementType;
use AdvisingApp\Consent\Models\ConsentAgreement;
use App\Filament\Tables\Columns\IdColumn;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class ConsentAgreementsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->query(ConsentAgreement::query())
            ->columns([
                IdColumn::make(),
                TextColumn::make('type')
                    ->formatStateUsing(fn (ConsentAgreementType $state): ?string => $state->getLabel()),
                TextColumn::make('title'),
            ])
            ->recordAction(fn (ConsentAgreement $record): ?string => auth()->user()?->can('update', $record) ? 'edit' : null)
            ->recordActions([
                EditAction::make('edit')
                    ->authorize('update')
                    ->modalSubmitAction(false)
                    ->extraModalFooterActions([
                        Action::make('save_changes')
                            ->requiresConfirmation()
                            ->modalIconColor('warning')
                            ->modalHeading(fn (ConsentAgreement $record): string => "Save Changes to {$record->title}?")
                            ->modalDescription(fn (ConsentAgreement $record): string => $record->type->getModalDescription())
                            ->modalSubmitActionLabel('I understand, save changes')
                            ->action(function (Action $action): void {
                                $livewire = $action->getLivewire();

                                if (! is_object($livewire)) {
                                    return;
                                }

                                if (! method_exists($livewire, 'unmountAction') || ! method_exists($livewire, 'callMountedAction')) {
                                    return;
                                }

                                $livewire->unmountAction();
                                $livewire->callMountedAction();
                            }),
                    ])
                    ->schema(fn (Schema $schema): Schema => self::configureEditForm($schema)),
            ])
            ->toolbarActions([]);
    }

    public static function configureEditForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('type')
                    ->formatStateUsing(fn ($state) => ConsentAgreementType::from($state)->getLabel())
                    ->disabled()
                    ->helperText('This field is not editable.'),
                TextInput::make('title')
                    ->required()
                    ->maxLength(255)
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule): Unique => $rule->withoutTrashed(),
                    ),
                Fieldset::make('Content')
                    ->schema([
                        Textarea::make('description')
                            ->required()
                            ->columnSpanFull(),
                        Textarea::make('body')
                            ->required()
                            ->rows(5)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
