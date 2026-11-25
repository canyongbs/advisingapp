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

namespace AdvisingApp\Organization\Filament\Resources\Organizations\Schemas;

use AdvisingApp\Organization\Models\Organization;
use Filament\Infolists\Components\SpatieMediaLibraryImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OrganizationInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Primary Info')
                    ->schema([
                        TextEntry::make('name')
                            ->label('Organization Name'),
                        TextEntry::make('email')
                            ->label('Organization Email')
                            ->placeholder('-'),
                        TextEntry::make('phone_number')
                            ->label('Organization Phone Number')
                            ->placeholder('-'),
                        SpatieMediaLibraryImageEntry::make('logo')
                            ->visibility('private')
                            ->label('Organization Logo')
                            ->collection('organization_logo'),
                        TextEntry::make('domains')
                            ->state(fn (Organization $record): array => collect($record->domains)->pluck('domain')->all())
                            ->listWithLineBreaks()
                            ->placeholder('-')
                            ->columnSpanFull(),
                    ])
                    ->columns()
                    ->columnSpanFull(),
                Section::make('Additional Info')
                    ->schema([
                        TextEntry::make('website')
                            ->placeholder('-'),
                        TextEntry::make('industry.name')
                            ->label('Industry')
                            ->placeholder('-'),
                        TextEntry::make('type.name')
                            ->label('Type')
                            ->placeholder('-'),
                        TextEntry::make('number_of_employees')
                            ->label('Number of Employees')
                            ->placeholder('-'),
                        TextEntry::make('description')
                            ->placeholder('-')
                            ->columnSpanFull(),
                    ])
                    ->columns()
                    ->columnSpanFull(),
                Section::make('Address Info')
                    ->schema([
                        TextEntry::make('address')
                            ->placeholder('-')
                            ->columnSpanFull(),
                        TextEntry::make('city')
                            ->placeholder('-'),
                        TextEntry::make('state')
                            ->placeholder('-'),
                        TextEntry::make('postalcode')
                            ->label('Postal Code')
                            ->placeholder('-'),
                        TextEntry::make('country')
                            ->placeholder('-'),
                    ])
                    ->columns()
                    ->columnSpanFull(),
                Section::make('Social Media Info')
                    ->schema([
                        TextEntry::make('linkedin_url')
                            ->label('LinkedIn URL')
                            ->placeholder('-'),
                        TextEntry::make('facebook_url')
                            ->label('Facebook URL')
                            ->placeholder('-'),
                        TextEntry::make('twitter_url')
                            ->label('Twitter URL')
                            ->placeholder('-'),
                    ])
                    ->columns()
                    ->columnSpanFull(),
                Section::make('Domains')
                    ->schema([
                        TextEntry::make('domains')
                            ->hiddenLabel()
                            ->state(fn (Organization $record): array => collect($record->domains)->pluck('domain')->all())
                            ->listWithLineBreaks()
                            ->placeholder('-'),
                    ])
                    ->columnSpanFull(),
            ]);
    }
}
