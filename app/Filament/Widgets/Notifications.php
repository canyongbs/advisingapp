<?php

/*
<COPYRIGHT>

    Copyright © 2016-2027, Canyon GBS Inc. All rights reserved.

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

namespace App\Filament\Widgets;

use Carbon\CarbonInterface;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\WithPagination;

class Notifications extends Widget
{
    use WithPagination;

    protected string $view = 'filament.widgets.notifications';

    protected int | string | array $columnSpan = 'full';

    /**
     * @param  array<string>  $ids
     */
    #[On('notificationsClosed')]
    public function removeNotifications(array $ids): void
    {
        $this->getNotificationsQuery()
            ->whereIn('id', array_filter($ids, Str::isUuid(...)))
            ->delete();
    }

    #[On('databaseNotificationsCleared')]
    public function refreshNotifications(): void {}

    public function clearNotifications(): void
    {
        $this->getNotificationsQuery()->delete();
    }

    public function markAllNotificationsAsRead(): void
    {
        $this->getUnreadNotificationsQuery()->update(['read_at' => now()]);
    }

    /**
     * @return Paginator<int, DatabaseNotification>
     */
    public function getNotifications(): Paginator
    {
        $notifications = $this->getNotificationsQuery()->simplePaginate(10);

        if ($notifications->isEmpty() && $this->getPage() > 1) {
            $this->previousPage();

            return $this->getNotifications();
        }

        return $notifications;
    }

    /**
     * @return Builder<DatabaseNotification>|Relation<DatabaseNotification, *, *>
     */
    public function getNotificationsQuery(): Builder | Relation
    {
        return auth()->user()->notifications()->where('data->format', 'filament');
    }

    /**
     * @return Builder<DatabaseNotification>|Relation<DatabaseNotification, *, *>
     */
    public function getUnreadNotificationsQuery(): Builder | Relation
    {
        return $this->getNotificationsQuery()->unread();
    }

    public function getUnreadNotificationsCount(): int
    {
        return $this->getUnreadNotificationsQuery()->count();
    }

    public function getBroadcastChannel(): ?string
    {
        $user = auth()->user();

        if (! $user) {
            return null;
        }

        if (method_exists($user, 'receivesBroadcastNotificationsOn')) {
            return $user->receivesBroadcastNotificationsOn();
        }

        $userClass = str_replace('\\', '.', $user::class);

        return "{$userClass}.{$user->getKey()}";
    }

    public function getNotification(DatabaseNotification $notification): Notification
    {
        return Notification::fromDatabase($notification)
            ->date($this->formatNotificationDate($notification->getAttributeValue('created_at')));
    }

    /**
     * @return array<string>
     */
    public function queryStringHandlesPagination(): array
    {
        return [];
    }

    protected function formatNotificationDate(CarbonInterface $date): string
    {
        return $date->diffForHumans();
    }
}
