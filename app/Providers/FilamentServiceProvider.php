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

namespace App\Providers;

use App\Models\Export;
use App\Models\FailedImportRow;
use App\Models\Import;
use App\Models\User;
use App\Settings\DisplaySettings;
use CanyonGBS\Common\Filament\Forms\Components\PhoneInput\PhoneInput;
use CanyonGBS\Common\Filament\Forms\Components\PhoneInput\PhoneInputNumberType;
use CanyonGBS\Common\Filament\Infolists\Components\PhoneInput\PhoneEntry;
use Filament\Actions\AssociateAction;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Actions\DissociateAction;
use Filament\Actions\DissociateBulkAction;
use Filament\Actions\Exports\Models\Export as BaseExport;
use Filament\Actions\ImportAction;
use Filament\Actions\Imports\Models\FailedImportRow as BaseFailedImportRow;
use Filament\Actions\Imports\Models\Import as BaseImport;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\QueryBuilder\Forms\Components\RuleBuilder;
use Filament\QueryBuilder\View\QueryBuilderIconAlias;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentColor;
use Filament\Support\Facades\FilamentIcon;
use Filament\Support\Facades\FilamentView;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class FilamentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BaseExport::class, Export::class);
        $this->app->bind(BaseImport::class, Import::class);
        $this->app->bind(BaseFailedImportRow::class, FailedImportRow::class);
    }

    public function boot(): void
    {
        // Changes to colors also need to be reflected in tailwind.config.js
        FilamentColor::register([
            'danger' => Color::Red,
            'gray' => Color::Zinc,
            'info' => Color::Blue,
            // Trout
            'primary' => [
                50 => '#f6f7f9',
                100 => '#ededf1',
                200 => '#d7d9e0',
                300 => '#b4b9c5',
                400 => '#8b92a5',
                500 => '#6d758a',
                600 => '#575d72',
                700 => '#4d5264',
                800 => '#3e424e',
                900 => '#363944',
                950 => '#24252d',
            ],
            'success' => Color::Green,
            'warning' => Color::Amber,
            'black' => [
                50 => '#f6f6f6',
                100 => '#e7e7e7',
                200 => '#d1d1d1',
                300 => '#b0b0b0',
                400 => '#888888',
                500 => '#6d6d6d',
                600 => '#5d5d5d',
                700 => '#4f4f4f',
                800 => '#454545',
                900 => '#3d3d3d',
                950 => '#000000',
            ],
            'white' => [
                50 => '#ffffff',
                100 => '#efefef',
                200 => '#dcdcdc',
                300 => '#bdbdbd',
                400 => '#989898',
                500 => '#7c7c7c',
                600 => '#656565',
                700 => '#525252',
                800 => '#464646',
                900 => '#3d3d3d',
                950 => '#292929',
            ],
            'dodger-blue' => [
                50 => '#eef3ff',
                100 => '#dae4ff',
                200 => '#bcd0ff',
                300 => '#8fb3ff',
                400 => '#5989ff',
                500 => '#3f69fe',
                600 => '#1d3ef3',
                700 => '#152ae0',
                800 => '#1824b5',
                900 => '#19258f',
                950 => '#141957',
            ],
            'java' => [
                50 => '#f1fcfa',
                100 => '#d1f6f1',
                200 => '#a4ebe3',
                300 => '#6edad1',
                400 => '#40c1bb',
                500 => '#2bb8b3',
                600 => '#1c8583',
                700 => '#1b6a6a',
                800 => '#1a5555',
                900 => '#1a4747',
                950 => '#09292a',
            ],
            'bright-sun' => [
                50 => '#fffbeb',
                100 => '#fff4c6',
                200 => '#fee989',
                300 => '#fed43f',
                400 => '#fec321',
                500 => '#f8a208',
                600 => '#db7a04',
                700 => '#b65607',
                800 => '#94420c',
                900 => '#79370e',
                950 => '#461b02',
            ],
            'jungle-mist' => [
                50 => '#f3f8f8',
                100 => '#e0eded',
                200 => '#bed7d8',
                300 => '#9cc2c4',
                400 => '#6da0a3',
                500 => '#518589',
                600 => '#466e74',
                700 => '#3e5b60',
                800 => '#384e52',
                900 => '#324247',
                950 => '#1e2a2e',
            ],
            'deep-blush' => [
                50 => '#fcf3f9',
                100 => '#fbe8f6',
                200 => '#f8d2ee',
                300 => '#f4addf',
                400 => '#ec7ac8',
                500 => '#e151af',
                600 => '#cf3391',
                700 => '#b32376',
                800 => '#942061',
                900 => '#7c1f53',
                950 => '#4b0c2f',
            ],
        ]);

        FilamentIcon::register([
            QueryBuilderIconAlias::OR_GROUP_BLOCK => Heroicon::ArrowsRightLeft,
        ]);

        RuleBuilder::configureUsing(fn (RuleBuilder $ruleBuilder): RuleBuilder => $ruleBuilder
            ->searchable()
            ->searchPrompt('Search filters')
            ->noSearchResultsMessage('No filters match your search.'));

        $defaultDateTimeDisplayFormat = 'M j, Y <\b\r /> <\s\p\a\n \c\l\a\s\s="\f\i-\d\a\t\e\t\i\m\e-\d\e\s\c\r\i\p\t\i\o\n">g:i a (T)</\s\p\a\n>';

        Table::configureUsing(fn (Table $table): Table => $table->defaultDateTimeDisplayFormat('M j, Y g:i a'));
        Schema::configureUsing(fn (Schema $infolist): Schema => $infolist
            ->defaultDateTimeDisplayFormat($defaultDateTimeDisplayFormat)
            ->defaultTimeDisplayFormat('g:i a'));

        FilamentView::registerRenderHook(
            'panels::footer',
            fn (): View => view('filament.footer'),
        );

        Select::configureUsing(function (Select $component): void {
            $component->native(false);
        });

        SelectFilter::configureUsing(function (SelectFilter $component): void {
            $component->native(false);
        });

        DateTimePicker::configureUsing(function (DateTimePicker $component): void {
            if ($component instanceof DatePicker) {
                return;
            }

            $timezone = app(DisplaySettings::class)->getTimezone();
            $timezoneLabel = app(DisplaySettings::class)->getTimezoneLabel();

            $component
                ->defaultDateTimeDisplayFormat('M j, Y g:i a')
                ->defaultDateTimeWithSecondsDisplayFormat('M j, Y g:i:s a')
                ->defaultTimeDisplayFormat('g:i a')
                ->defaultTimeWithSecondsDisplayFormat('g:i:s a')
                ->timezone($timezone)
                ->hintIcon('heroicon-m-clock')
                ->hintIconTooltip("This time is set in {$timezoneLabel}.");
        });

        TextColumn::configureUsing(function (TextColumn $column): void {
            $timezone = app(DisplaySettings::class)->getTimezone();
            $timezoneLabel = app(DisplaySettings::class)->getTimezoneLabel();

            $column
                ->placeholder('N/A')
                ->timezone(function (TextColumn $column) use ($timezone): ?string {
                    if ($column->isDateTime()) {
                        return $timezone;
                    }

                    return null;
                })
                ->tooltip(function (TextColumn $column, mixed $state) use ($timezoneLabel): ?string {
                    if ($column->isDateTime() && ! blank($state)) {
                        return "This time is set in {$timezoneLabel}.";
                    }

                    return null;
                })
                ->html(function (TextColumn $column): bool {
                    return $column->isDateTime();
                });
        });

        ColorColumn::configureUsing(fn (ColorColumn $column): ColorColumn => $column->placeholder('N/A'));

        IconColumn::configureUsing(fn (IconColumn $column): IconColumn => $column->placeholder('N/A'));

        TextEntry::configureUsing(function (TextEntry $entry): void {
            $timezone = app(DisplaySettings::class)->getTimezone();
            $timezoneLabel = app(DisplaySettings::class)->getTimezoneLabel();

            $entry
                ->placeholder('N/A')
                ->timezone(function (TextEntry $column) use ($timezone): ?string {
                    if ($column->isDateTime()) {
                        return $timezone;
                    }

                    return null;
                })
                ->hintIcon(function (TextEntry $entry, $state): ?string {
                    if ($entry->isDateTime() && ! blank($state)) {
                        return 'heroicon-m-clock';
                    }

                    return null;
                })
                ->hintIconTooltip(function (TextEntry $entry, $state) use ($timezoneLabel): ?string {
                    if ($entry->isDateTime() && ! blank($state)) {
                        return "This time is set in {$timezoneLabel}.";
                    }

                    return null;
                })
                ->html(function (TextEntry $entry): bool {
                    return $entry->isDateTime();
                });
        });

        Toggle::macro('lockedWithoutAnyLicenses', function (User $user, array $licenses) {
            /** @var Toggle $this */
            return $this->disabled(! $user->hasAnyLicense($licenses))
                ->hintIcon(fn (Toggle $component): ?string => $component->isDisabled() ? 'heroicon-m-lock-closed' : null)
                ->hintIconTooltip('A CRM license is required for our public profile features.');
        });

        Checkbox::macro('lockedWithoutAnyLicenses', function (User $user, array $licenses) {
            /** @var Checkbox $this */
            return $this->disabled(! $user->hasAnyLicense($licenses))
                ->hintIcon(fn (Checkbox $component): ?string => $component->isDisabled() ? 'heroicon-m-lock-closed' : null)
                ->hintIconTooltip('A CRM license is required for our public profile features.');
        });

        PhoneInput::configureUsing(function (PhoneInput $phoneInput): void {
            $phoneInput->defaultCountry('US')
                ->initialCountry('US')
                ->strictMode()
                ->validateFor(
                    lenient: true,
                )
                ->disableLookup();
        });

        PhoneEntry::configureUsing(function (PhoneEntry $phoneEntry): void {
            $phoneEntry->displayFormat(PhoneInputNumberType::INTERNATIONAL);
        });

        Table::configureUsing(function (Table $table) use ($defaultDateTimeDisplayFormat): void {
            $table
                ->deferFilters(false)
                ->defaultDateTimeDisplayFormat($defaultDateTimeDisplayFormat)
                ->defaultTimeDisplayFormat('g:i a')
                ->paginationPageOptions([5, 10, 20])
                ->defaultPaginationPageOption(fn (Component $livewire): int => $livewire instanceof TableWidget ? 5 : 10);
        });

        Fieldset::configureUsing(fn (Fieldset $fieldset): Fieldset => $fieldset
            ->columnSpanFull());

        Grid::configureUsing(fn (Grid $grid): Grid => $grid
            ->columnSpanFull());

        Section::configureUsing(fn (Section $section): Section => $section
            ->columnSpanFull());

        Textarea::configureUsing(function (Textarea $textarea): void {
            $textarea->disableGrammarly();
        });

        ReplicateAction::configureUsing(fn (ReplicateAction $replicateAction): ReplicateAction => $replicateAction
            ->label('Duplicate')
            ->modalSubmitActionLabel('Duplicate')
            ->modalHeading('Duplicate'));

        // Relation manager associate/dissociate/attach/detach actions are not authorized by
        // Filament out of the box. Because read-only relation managers on resource view pages
        // are disabled for this panel, these actions would otherwise be available to anyone who
        // can view the owner record. Gate them behind the "update" ability of the owner record.
        // Typing $livewire as ManageRelatedRecords|RelationManager also guards against these
        // actions ever being used outside of a relation manager (it would throw).
        $authorizeRelationManagerOwnerUpdate = function (AssociateAction | AttachAction | DetachAction | DissociateAction | DetachBulkAction | DissociateBulkAction $action): void {
            $action->authorize(
                fn (ManageRelatedRecords | RelationManager $livewire): bool => auth()->user()->can('update', $livewire->getOwnerRecord()),
            );
        };

        AssociateAction::configureUsing($authorizeRelationManagerOwnerUpdate);
        AttachAction::configureUsing($authorizeRelationManagerOwnerUpdate);
        DetachAction::configureUsing($authorizeRelationManagerOwnerUpdate);
        DissociateAction::configureUsing($authorizeRelationManagerOwnerUpdate);
        DetachBulkAction::configureUsing($authorizeRelationManagerOwnerUpdate);
        DissociateBulkAction::configureUsing($authorizeRelationManagerOwnerUpdate);

        ImportAction::configureUsing(function (ImportAction $action): void {
            $action->after(function (array $data, ImportAction $action): void {
                $file = $data['file'] ?? null;

                if (! $file instanceof TemporaryUploadedFile) {
                    return;
                }

                $import = Import::query()
                    ->where('user_id', auth()->id())
                    ->where('importer', $action->getImporter())
                    ->where('file_name', $file->getClientOriginalName())
                    ->latest()
                    ->first();

                if (! $import) {
                    return;
                }

                $file->storeAs('imports', "{$import->getKey()}.csv");
            });
        });
    }
}
