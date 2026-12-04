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

namespace AdvisingApp\MeetingCenter\Filament\Resources\Events\Actions;

use AdvisingApp\MeetingCenter\Actions\DuplicateEvent;
use AdvisingApp\MeetingCenter\Filament\Resources\Events\EventResource;
use AdvisingApp\MeetingCenter\Models\Event;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\TextInput;
use Illuminate\Validation\Rules\Unique;

class DuplicateEventAction
{
    public static function make(): ReplicateAction
    {
        return ReplicateAction::make('Duplicate')
            ->modalHeading('Duplicate Event')
            ->slideOver()
            ->mutateRecordDataUsing(function (array $data): array {
                $data['title'] = "Copy - {$data['title']}";

                return $data;
            })
            ->schema([
                TextInput::make('title')
                    ->label('Title')
                    ->required()
                    ->maxLength(255)
                    ->unique(
                        table: 'events',
                        column: 'title',
                        modifyRuleUsing: fn (Unique $rule): Unique => $rule->withoutTrashed(),
                    ),
            ])
            ->beforeReplicaSaved(function (Event $replica, array $data): void {
                $replica->title = $data['title'];
            })
            ->after(function (Event $replica, Event $record): void {
                resolve(DuplicateEvent::class, ['original' => $record, 'replica' => $replica])();
            })
            ->successRedirectUrl(fn (Event $replica): ?string => self::getReplicaUrl($replica));
    }

    /**
     * Duplicating only requires the create permission, so users who cannot open the copy stay on the list.
     */
    private static function getReplicaUrl(Event $replica): ?string
    {
        if (EventResource::canEdit($replica)) {
            return EventResource::getUrl('view', ['record' => $replica, 'tab' => 'details']);
        }

        if (EventResource::canView($replica)) {
            return EventResource::getUrl('view', ['record' => $replica]);
        }

        return null;
    }
}
