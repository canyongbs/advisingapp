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

namespace AdvisingApp\Organization\Filament\Resources\Organizations\Tables;

use AdvisingApp\Organization\Models\Organization;
use CanyonGBS\Common\Filament\Actions\ArchiveBulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class OrganizationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Organization Name')
                    ->description(
                        fn (Organization $record): ?string => filled($record->description)
                        ? Str::limit($record->description, 50)
                        : null
                    )
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email'),
                TextColumn::make('phone_number'),
                TextColumn::make('website'),
                TextColumn::make('industry.name')
                    ->label('Industry')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('address')
                    ->description(function (Organization $record): ?HtmlString {
                        $lines = array_filter([
                            collect([$record->city, $record->state])->filter()->implode(', '),
                            collect([$record->postalcode, $record->country])->filter()->implode(' '),
                        ]);

                        return filled($lines) ? new HtmlString(implode('<br>', array_map(fn (string $line): string => e($line), $lines))) : null;
                    }),
                TextColumn::make('domains')
                    ->state(fn (Organization $record): array => collect($record->domains)->pluck('domain')->all())
                    ->listWithLineBreaks(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ArchiveBulkAction::make(),
                ]),
            ]);
    }
}
