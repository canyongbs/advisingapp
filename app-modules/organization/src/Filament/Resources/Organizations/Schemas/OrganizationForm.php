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
use AdvisingApp\Organization\Models\OrganizationIndustry;
use AdvisingApp\Organization\Models\OrganizationType;
use AdvisingApp\Organization\Rules\OrganizationNameNotArchived;
use AdvisingApp\Organization\Rules\UniqueOrganizationDomain;
use App\DataTransferObjects\AutocompletedAddress;
use App\Filament\Forms\Components\AddressInput;
use DefStudio\SearchableInput\DTO\SearchResult;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use Throwable;
use Ysfkaya\FilamentPhoneInput\Forms\PhoneInput;

class OrganizationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Primary Info')
                    ->schema([
                        TextInput::make('name')
                            ->label('Organization Name')
                            ->required()
                            ->maxLength(255)
                            // Stops at the first failure, so an archived match shows its own message instead of the generic unique one.
                            ->rule('bail')
                            ->rule(fn (?Organization $record): OrganizationNameNotArchived => new OrganizationNameNotArchived($record))
                            ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule): Unique => $rule->withoutTrashed()),
                        TextInput::make('email')
                            ->label('Organization Email')
                            ->email()
                            ->maxLength(255),
                        PhoneInput::make('phone_number')
                            ->label('Organization Phone Number'),
                        SpatieMediaLibraryFileUpload::make('logo')
                            ->label('Organization Logo')
                            ->collection('organization_logo')
                            ->image(),
                        Repeater::make('domains')
                            ->table([
                                TableColumn::make('Domain'),
                            ])
                            ->schema([
                                TextInput::make('domain')
                                    ->required()
                                    ->maxLength(255)
                                    ->regex(Organization::DOMAIN_PATTERN)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (?string $state, Set $set): mixed => $set('domain', filled($state) ? Str::lower($state) : $state))
                                    ->distinct()
                                    ->validationMessages([
                                        'distinct' => 'This :attribute is already in use and may not be used a second time.',
                                    ])
                                    ->rule(fn (?Organization $record): UniqueOrganizationDomain => new UniqueOrganizationDomain($record?->getKey())),
                            ])
                            ->defaultItems(0)
                            ->reorderable(false)
                            ->addActionLabel('Add domains')
                            ->grid(2)
                            ->columnSpanFull(),
                    ])
                    ->columns()
                    ->columnSpanFull(),
                Section::make('Additional Info')
                    ->schema([
                        TextInput::make('website')
                            ->url()
                            ->maxLength(255),
                        Select::make('industry_id')
                            ->label('Industry')
                            ->relationship('industry', 'name')
                            ->default(fn (): ?string => OrganizationIndustry::query()->where('is_default', true)->first()?->getKey()),
                        Select::make('type_id')
                            ->label('Type')
                            ->relationship('type', 'name')
                            ->default(fn (): ?string => OrganizationType::query()->where('is_default', true)->first()?->getKey()),
                        TextInput::make('number_of_employees')
                            ->label('Number of Employees')
                            ->integer()
                            ->minValue(0),
                        Textarea::make('description')
                            ->columnSpanFull(),
                    ])
                    ->columns()
                    ->columnSpanFull(),
                Section::make('Address Info')
                    ->schema([
                        AddressInput::make()
                            ->maxLength(255)
                            ->columnSpanFull()
                            ->onItemSelected(function (SearchResult $item, ?Set $set = null): void {
                                assert($set instanceof Set);

                                try {
                                    $data = $item->get('data');

                                    if (! $data instanceof AutocompletedAddress) {
                                        $data = AutocompletedAddress::from($data);
                                    }

                                    $set('address', $data->line1);
                                    $set('city', $data->city);
                                    $set('state', $data->state);
                                    $set('postalcode', $data->postalCode);
                                    $set('country', $data->country);
                                } catch (Throwable $exception) {
                                    if (! session()->has('has_aws_geo_places_error_notification_sent')) {
                                        Notification::make()
                                            ->title('Failed to fetch address suggestions')
                                            ->body('An error occurred while fetching address suggestions. Please try again later.')
                                            ->danger()
                                            ->send();

                                        session()->put('has_aws_geo_places_error_notification_sent', true);
                                    }

                                    report($exception);
                                }
                            }),
                        TextInput::make('city')
                            ->maxLength(255),
                        TextInput::make('state')
                            ->maxLength(255),
                        TextInput::make('postalcode')
                            ->label('Postal Code')
                            ->maxLength(255),
                        TextInput::make('country')
                            ->maxLength(255),
                    ])
                    ->columns()
                    ->columnSpanFull(),
                Section::make('Social Media Info')
                    ->schema([
                        TextInput::make('linkedin_url')
                            ->label('LinkedIn URL')
                            ->url()
                            ->maxLength(255),
                        TextInput::make('facebook_url')
                            ->label('Facebook URL')
                            ->url()
                            ->maxLength(255),
                        TextInput::make('twitter_url')
                            ->label('Twitter URL')
                            ->url()
                            ->maxLength(255),
                    ])
                    ->columns()
                    ->columnSpanFull(),
                Section::make('Domains')
                    ->schema([
                        Repeater::make('domains')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make('Domain'),
                            ])
                            ->schema([
                                TextInput::make('domain')
                                    ->label('Domain')
                                    ->required()
                                    ->maxLength(255)
                                    ->regex(Organization::DOMAIN_PATTERN)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (?string $state, Set $set): mixed => $set('domain', filled($state) ? Str::lower($state) : $state))
                                    ->distinct()
                                    ->validationMessages([
                                        'distinct' => 'This :attribute is already in use and may not be used a second time.',
                                    ])
                                    ->rule(fn (?Organization $record): UniqueOrganizationDomain => new UniqueOrganizationDomain($record?->getKey())),
                            ])
                            ->defaultItems(0)
                            ->reorderable(false)
                            ->addActionLabel('Add domain'),
                    ])
                    ->columnSpanFull(),
            ]);
    }
}
