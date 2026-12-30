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

namespace App\Filament\Pages;

use App\Actions\ConnectToApidapter;
use App\Exceptions\CouldNotConnectToApidapterException;
use App\Features\ApidapterConnectionFeature;
use App\Filament\Clusters\ProductIntegrations;
use App\Models\User;
use App\Settings\ApidapterSettings;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Where a super admin connects this tenant to an Apidapter connector, using a
 * connection code from Apidapter, and disconnects it again.
 *
 * @property-read Schema $form
 */
class ManageApidapterSettings extends Page
{
    protected static ?string $title = 'Apidapter';

    protected static ?string $navigationLabel = 'Apidapter';

    protected static ?string $cluster = ProductIntegrations::class;

    protected static ?int $navigationSort = 5;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return ApidapterConnectionFeature::active() && $user instanceof User && $user->isSuperAdmin();
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function content(Schema $schema): Schema
    {
        $settings = app(ApidapterSettings::class);

        if ($settings->isConnected()) {
            return $schema->components([
                Section::make('Connected')
                    ->key('connection')
                    ->description('Apidapter can reach this tenant through its connector.')
                    ->schema([
                        TextEntry::make('connected_at')
                            ->label('Connected')
                            ->state($settings->connected_at)
                            ->dateTime(),
                        TextEntry::make('connector_id')
                            ->label('Connector ID')
                            ->state($settings->connector_id),
                    ])
                    ->columns(2)
                    ->footer([
                        Actions::make([
                            Action::make('disconnect')
                                ->color('danger')
                                ->requiresConfirmation()
                                ->modalDescription('Apidapter will no longer be able to reach this tenant until it is connected again.')
                                ->authorize(fn (): bool => static::canAccess())
                                ->action(function (ApidapterSettings $settings): void {
                                    $settings->disconnect();

                                    Notification::make()
                                        ->success()
                                        ->title('Disconnected from Apidapter')
                                        ->send();

                                    $this->redirect(static::getUrl());
                                }),
                        ])
                            ->key('connectionActions'),
                    ]),
            ]);
        }

        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('connect')
                ->footer([
                    Actions::make([
                        Action::make('connect')
                            ->submit('connect'),
                    ])
                        ->key('form-actions'),
                ]),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->label('Connection code')
                    ->helperText('In Apidapter, open the connector for this tenant, press Connect, and paste the connection code it shows here.')
                    ->required()
                    ->maxLength(2048),
            ])
            ->statePath('data');
    }

    public function connect(ConnectToApidapter $connectToApidapter): void
    {
        abort_unless(static::canAccess(), 403);

        $code = $this->form->getState()['code'] ?? null;

        try {
            $connectToApidapter(is_string($code) ? $code : '');
        } catch (CouldNotConnectToApidapterException $exception) {
            Notification::make()
                ->danger()
                ->title('Could not connect to Apidapter')
                ->body($exception->getMessage())
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title('Connected to Apidapter')
            ->body('Finish by checking for the connection on the connector in Apidapter.')
            ->send();

        $this->redirect(static::getUrl());
    }
}
