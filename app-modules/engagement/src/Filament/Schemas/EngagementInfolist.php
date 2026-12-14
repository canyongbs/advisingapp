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

namespace AdvisingApp\Engagement\Filament\Schemas;

use AdvisingApp\Engagement\Filament\Schemas\Components\EngagementAttachmentsEntry;
use AdvisingApp\Engagement\Filament\Schemas\Components\EngagementFromEntry;
use AdvisingApp\Engagement\Models\Engagement;
use AdvisingApp\Notification\Enums\NotificationChannel;
use AdvisingApp\Notification\Models\EmailMessageEvent;
use AdvisingApp\Notification\Models\SmsMessageEvent;
use AdvisingApp\StudentDataModel\Models\Contracts\Educatable;
use App\Infolists\Components\EngagementBody;
use Carbon\CarbonInterface;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class EngagementInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(fn (Engagement $record): string => match ($record->channel) {
                    NotificationChannel::Sms => 'Text Message Header',
                    default => 'Email Header',
                })
                    ->key('header')
                    ->schema([
                        EngagementFromEntry::make(),
                        TextEntry::make('created_by')
                            ->label('Created By')
                            ->state(fn (Engagement $record): ?string => $record->user?->name)
                            ->placeholder('N/A')
                            ->inlineLabel(),
                        TextEntry::make('date')
                            ->state(fn (Engagement $record): ?CarbonInterface => $record->dispatched_at ?? $record->scheduled_at)
                            ->dateTime()
                            ->placeholder('Not sent')
                            ->inlineLabel(),
                        TextEntry::make('to')
                            ->state(function (Engagement $record): ?string {
                                $recipient = $record->recipient;

                                if (! $recipient instanceof Educatable) {
                                    return $record->getRecipientRoute();
                                }

                                $label = Str::ucfirst($recipient::getLabel());

                                return "{$recipient->getAttribute($recipient::displayNameKey())} <{$record->getRecipientRoute()}> ({$label})";
                            })
                            ->placeholder('N/A')
                            ->inlineLabel(),
                        TextEntry::make('subject')
                            ->state(fn (Engagement $record): string => (string) $record->getSubject())
                            ->visible(fn (Engagement $record): bool => $record->channel === NotificationChannel::Email)
                            ->inlineLabel(),
                        EngagementAttachmentsEntry::make()
                            ->visible(fn (Engagement $record): bool => $record->channel === NotificationChannel::Email),
                    ]),
                Tabs::make()
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make('body')
                            ->key('bodyTab')
                            ->label(fn (Engagement $record): string => match ($record->channel) {
                                NotificationChannel::Sms => 'Message Body',
                                default => 'Email Body',
                            })
                            ->schema([
                                EngagementBody::make('body')
                                    ->hiddenLabel()
                                    ->state(fn (Engagement $record): HtmlString => $record->getBody())
                                    ->columnSpanFull(),
                            ]),
                        Tab::make('Events')
                            ->schema([
                                RepeatableEntry::make('message_events')
                                    ->state(fn (Engagement $record) => match ($record->channel) {
                                        NotificationChannel::Email => $record->latestEmailMessage?->events()->orderByOccurrenceDesc()->get() ?? [],
                                        NotificationChannel::Sms => $record->latestSmsMessage?->events()->orderByOccurrenceDesc()->get() ?? [],
                                        default => [],
                                    })
                                    ->schema([
                                        Section::make()
                                            ->schema([
                                                TextEntry::make('type')
                                                    ->state(fn (EmailMessageEvent | SmsMessageEvent $record): string => $record->type->getLabel()),
                                                TextEntry::make('occurred_at')
                                                    ->dateTime()
                                                    ->state(fn (EmailMessageEvent | SmsMessageEvent $record): string => $record->occurred_at->format('Y-m-d H:i:s')),
                                            ])
                                            ->columns(),
                                    ])
                                    ->contained(false),
                            ]),
                    ]),
            ]);
    }
}
