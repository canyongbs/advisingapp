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

namespace AdvisingApp\IntegrationTwilio\Filament\Pages;

use AdvisingApp\IntegrationTwilio\Settings\TwilioSettings;
use AdvisingApp\Notification\Enums\SmsMessagingProvider;
use AdvisingApp\StudentDataModel\Contracts\PhoneNumberLookupService;
use AdvisingApp\StudentDataModel\Jobs\QueuePhoneNumberLookups;
use App\Filament\Clusters\ProductIntegrations;
use App\Models\User;
use CanyonGBS\Common\Filament\Forms\Components\PhoneInput\PhoneInput;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class ManageMessagingSettings extends SettingsPage
{
    protected static string $settings = TwilioSettings::class;

    protected static ?string $title = 'Messaging Settings';

    protected static ?string $navigationLabel = 'Messaging';

    protected static ?int $navigationSort = 40;

    protected static ?string $cluster = ProductIntegrations::class;

    protected bool $lookupWasConfiguredBeforeSave = false;

    public static function canAccess(): bool
    {
        $user = auth()->guard('web')->user();

        assert($user instanceof User);

        return $user->isSuperAdmin();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Toggle::make('is_enabled')
                    ->label('Enabled')
                    ->live(),
                Toggle::make('is_demo_mode_enabled')
                    ->label('SMS Demo Mode')
                    ->helperText('When enabled, no messages will be sent.')
                    ->live(),
                Toggle::make('is_demo_auto_reply_mode_enabled')
                    ->label('SMS Demo Autoreply')
                    ->helperText('When enabled, SMS messages will receive an automatic reply.'),
                Section::make()
                    ->schema([
                        Select::make('provider')
                            ->label('Provider')
                            ->options(SmsMessagingProvider::class)
                            ->enum(SmsMessagingProvider::class)
                            ->required()
                            ->live(),
                        PhoneInput::make('from_number')
                            ->required(),
                        TextInput::make('account_sid')
                            ->label('Account SID')
                            ->string()
                            ->required()
                            ->password()
                            ->revealable()
                            ->visible(fn (Get $get): bool => $get('provider') === SmsMessagingProvider::Twilio),
                        TextInput::make('auth_token')
                            ->string()
                            ->required()
                            ->password()
                            ->revealable()
                            ->visible(fn (Get $get): bool => $get('provider') === SmsMessagingProvider::Twilio),
                        TextInput::make('telnyx_api_key')
                            ->label('API Key')
                            ->string()
                            ->required()
                            ->password()
                            ->revealable()
                            ->visible(fn (Get $get): bool => $get('provider') === SmsMessagingProvider::Telnyx),
                    ])
                    ->visible(fn (Get $get): bool => $get('is_enabled') && ! $get('is_demo_mode_enabled')),
            ]);
    }

    protected function beforeSave(): void
    {
        $this->lookupWasConfiguredBeforeSave = app(PhoneNumberLookupService::class)->isConfigured();
    }

    protected function afterSave(): void
    {
        // When messaging has just become usable again — enabled, demo mode off,
        // and a Telnyx key present — scan for phone numbers whose lookups were
        // skipped while it was unavailable so they can catch up.
        if ($this->lookupWasConfiguredBeforeSave) {
            return;
        }

        if (! app(PhoneNumberLookupService::class)->isConfigured()) {
            return;
        }

        dispatch(new QueuePhoneNumberLookups())->afterCommit();
    }
}
