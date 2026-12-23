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

namespace AdvisingApp\Ai\Filament\Resources\PromptTypes\Tables;

use AdvisingApp\Ai\Filament\Resources\PromptTypes\PromptTypeResource;
use AdvisingApp\Ai\Models\PromptType;
use App\Filament\Tables\Columns\IdColumn;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PromptTypesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->query(PromptType::query())
            ->columns([
                IdColumn::make(),
                TextColumn::make('title')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('description')
                    ->limit(50)
                    ->searchable(),
                TextColumn::make('prompts_count')
                    ->label('# of Prompts')
                    ->counts('prompts')
                    ->sortable(),
            ])
            ->recordUrl(fn (PromptType $record): ?string => match (true) {
                PromptTypeResource::canView($record) => PromptTypeResource::getUrl('view', ['record' => $record]),
                PromptTypeResource::canEdit($record) => PromptTypeResource::getUrl('edit', ['record' => $record]),
                default => null,
            })
            ->recordActions([
                ViewAction::make()
                    ->url(fn (PromptType $record): string => PromptTypeResource::getUrl('view', ['record' => $record]))
                    ->authorize('view'),
                EditAction::make()
                    ->url(fn (PromptType $record): string => PromptTypeResource::getUrl('edit', ['record' => $record]))
                    ->authorize('update'),
                DeleteAction::make()
                    ->authorize('delete'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->url(PromptTypeResource::getUrl('create'))
                    ->authorize('create', PromptType::class),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->authorize('deleteAny', PromptType::class)
                        ->authorizeIndividualRecords('delete')
                        ->using(function (DeleteBulkAction $action): void {
                            $records = $action->getIndividuallyAuthorizedSelectedRecords();
                            $deletedCount = PromptType::query()
                                ->whereKey($records->pluck('id')->all())
                                // Checked again at delete time, in case a prompt was linked after the policy check.
                                ->whereDoesntHave('prompts')
                                ->delete();
                            $action->reportBulkProcessingSuccessfulRecordsCount($deletedCount);
                        }),
                ]),
            ]);
    }
}
