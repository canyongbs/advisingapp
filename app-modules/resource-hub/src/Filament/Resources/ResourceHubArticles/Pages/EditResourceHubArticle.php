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

namespace AdvisingApp\ResourceHub\Filament\Resources\ResourceHubArticles\Pages;

use AdvisingApp\Authorization\Enums\LicenseType;
use AdvisingApp\ResourceHub\Filament\Actions\DraftResourceHubArticleWithAiAction;
use AdvisingApp\ResourceHub\Filament\Resources\ResourceHubArticles\ResourceHubArticleResource;
use AdvisingApp\ResourceHub\Models\ResourceHubCategory;
use AdvisingApp\ResourceHub\Models\ResourceHubQuality;
use AdvisingApp\ResourceHub\Models\ResourceHubStatus;
use AdvisingApp\StockMedia\Filament\Forms\RichContentPlugins\InsertImagePlugin;
use App\Filament\Forms\Components\UserSelect;
use Filament\Actions\Action as BaseAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\ToolbarButtonGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;

class EditResourceHubArticle extends EditRecord
{
    protected static string $resource = ResourceHubArticleResource::class;

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make()
                    ->tabs([
                        Tab::make('Content')
                            ->label('Resource')
                            ->schema([
                                RichEditor::make('article_details')
                                    ->hiddenLabel()
                                    ->json()
                                    ->toolbarButtons([
                                        ['bold', 'italic', 'underline', 'strike', 'subscript', 'superscript', 'link'],
                                        [ToolbarButtonGroup::make('Heading', ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'])->textualButtons(), 'blockquote', 'code', 'codeBlock', 'bulletList', 'orderedList', 'horizontalRule'],
                                        ['alignStart', 'alignCenter', 'alignEnd'],
                                        ['textColor', 'highlight', 'lead', 'small'],
                                        ['attachFiles', 'video'],
                                        ['grid', 'table', 'details'],
                                        ['clearFormatting'],
                                        ['undo', 'redo'],
                                    ])
                                    ->plugins([
                                        InsertImagePlugin::make(),
                                    ])
                                    ->resizableImages()
                                    ->columnSpanFull()
                                    ->extraInputAttributes([
                                        'style' => 'min-height: 32rem;',
                                    ]),
                                Actions::make([
                                    DraftResourceHubArticleWithAiAction::make(),
                                ])
                                    ->key('draft-with-ai')
                                    ->visible(
                                        auth()->user()->hasLicense(LicenseType::ConversationalAi)
                                    ),
                            ]),
                        Tab::make('Properties')
                            ->schema([
                                TextInput::make('title')
                                    ->label('Article Title')
                                    ->required()
                                    ->maxLength(255)
                                    ->unique(
                                        table: 'resource_hub_articles',
                                        column: 'title',
                                        ignoreRecord: true,
                                        modifyRuleUsing: fn (Unique $rule): Unique => $rule->withoutTrashed(),
                                    )
                                    ->suffixAction(
                                        BaseAction::make('saveArticleTitle')
                                            ->icon('heroicon-o-check')
                                            ->action(function (Model $record, $state): void {
                                                if ($record->title === $state) {
                                                    return;
                                                }

                                                if ($record->newQuery()->where('title', $state)->whereKeyNot($record->getKey())->exists()) {
                                                    Notification::make()
                                                        ->title('That title is already in use')
                                                        ->danger()
                                                        ->duration(3000)
                                                        ->send();

                                                    return;
                                                }

                                                $record->update([
                                                    'title' => $state,
                                                ]);

                                                if ($record->wasChanged('title')) {
                                                    Notification::make()
                                                        ->title("Title successfully updated to '{$record->title}'")
                                                        ->success()
                                                        ->duration(3000)
                                                        ->send();
                                                }
                                            }),
                                    )
                                    ->columnSpanFull(),
                                Textarea::make('notes')
                                    ->label('Notes')
                                    ->columnSpanFull()
                                    ->extraInputAttributes(['style' => 'min-height: 12rem;']),
                                Toggle::make('public')
                                    ->label('Public')
                                    ->default(false)
                                    ->onColor('success')
                                    ->offColor('gray'),
                                Toggle::make('has_table_of_contents')
                                    ->label('Table of Contents')
                                    ->default(false)
                                    ->onColor('success')
                                    ->offColor('gray'),
                            ])
                            ->columns(2),
                        Tab::make('Metadata')
                            ->schema([
                                Select::make('status_id')
                                    ->label('Status')
                                    ->relationship('status', 'name')
                                    ->searchable()
                                    ->preload()
                                    ->exists((new ResourceHubStatus())->getTable(), (new ResourceHubStatus())->getKeyName()),
                                Select::make('quality_id')
                                    ->label('Quality')
                                    ->relationship('quality', 'name')
                                    ->searchable()
                                    ->preload()
                                    ->exists((new ResourceHubQuality())->getTable(), (new ResourceHubQuality())->getKeyName()),
                                Select::make('category_id')
                                    ->label('Category')
                                    ->relationship('category', 'name')
                                    ->searchable()
                                    ->preload()
                                    ->exists((new ResourceHubCategory())->getTable(), (new ResourceHubCategory())->getKeyName()),
                                UserSelect::make('manager_ids')
                                    ->label('Managers')
                                    ->relationship('managers', 'name')
                                    ->multiple()
                                    ->preload()
                                    ->exists('users', 'id'),
                            ]),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Article details successfully saved';
    }

    protected function getFormActions(): array
    {
        return [
            BaseAction::make('cancel')
                ->label(__('filament-panels::resources/pages/edit-record.form.actions.cancel.label'))
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Discard Changes?')
                ->modalDescription('You have unsaved changes to this Resource Hub article. If you cancel now, all changes made during this editing session will be lost. This action cannot be undone.')
                ->modalSubmitActionLabel('Discard Changes')
                ->modalCancelActionLabel('Continue Editing')
                ->action(fn () => $this->redirect(ResourceHubArticleResource::getUrl('view', ['record' => $this->record]))),
            $this->getSubmitFormAction()->label('Save'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            BaseAction::make('save')
                ->action('save')
                ->button()
                ->color('primary')
                ->label('Save'),
        ];
    }
}
