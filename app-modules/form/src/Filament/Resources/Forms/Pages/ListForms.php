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

namespace AdvisingApp\Form\Filament\Resources\Forms\Pages;

use AdvisingApp\Form\Filament\Resources\Forms\Actions\DuplicateFormAction;
use AdvisingApp\Form\Filament\Resources\Forms\FormResource;
use AdvisingApp\Form\Filament\Resources\Forms\Schemas\FormAccessSettingsForm;
use AdvisingApp\Form\Models\Form;
use AdvisingApp\Form\Models\FormSubmission;
use App\Filament\Tables\Columns\IdColumn;
use CanyonGBS\Common\Filament\Actions\ArchiveBulkAction;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ListForms extends ListRecords
{
    protected ?string $heading = 'Online Forms';

    protected static string $resource = FormResource::class;

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query): void {
                $submissionsCountQuery = FormSubmission::query()
                    ->join('forms as version_forms', 'form_submissions.form_id', '=', 'version_forms.id')
                    ->whereColumn('version_forms.root_id', 'forms.root_id')
                    ->whereNull('form_submissions.archived_at')
                    ->selectRaw('count(*)');

                $query->addSelect([
                    'submissions_count' => $submissionsCountQuery,
                ]);
            })
            ->columns([
                IdColumn::make(),
                TextColumn::make('name')
                    ->description(fn (Form $record) => $record->title),
                TextColumn::make('submissions_count')
                    ->label('Submissions')
                    ->default(0),
            ])
            ->recordActions([
                DuplicateFormAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ArchiveBulkAction::make(),
                ]),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')
                ->authorize('create', Form::class)
                ->label('New')
                ->requiresConfirmation()
                ->modalHeading('Create New Form')
                ->modalDescription('Before creating your form, choose how people will access and submit it. These settings are permanent and cannot be changed later.')
                ->modalSubmitActionLabel('Continue')
                ->schema(fn (Schema $schema): Schema => FormAccessSettingsForm::configure($schema))
                ->action(function (array $data): void {
                    $this->redirect(FormResource::getUrl('create', [
                        'is_authenticated' => $data['is_authenticated'] ?? false,
                        'generate_prospects' => $data['generate_prospects'] ?? false,
                    ]));
                }),
        ];
    }
}
