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

use App\Filament\Widgets\Notifications;
use App\Models\User;
use Dom\HTMLDocument;
use Filament\Notifications\Notification;
use Livewire\Livewire;

use function Pest\Laravel\assertModelExists;
use function Pest\Laravel\assertModelMissing;
use function Tests\asSuperAdmin;

it('deletes closed notifications', function (): void {
    asSuperAdmin();

    $user = auth()->user();
    assert($user instanceof User);

    Notification::make()->title('Closed notification')->sendToDatabase($user);

    $notification = $user->notifications()->sole();

    Livewire::test(Notifications::class)
        ->dispatch('notificationsClosed', ids: [$notification->getKey(), 'not-a-uuid']);

    assertModelMissing($notification);
});

it('does not delete the notifications of another user', function (): void {
    asSuperAdmin();

    $otherUser = User::factory()->create();

    Notification::make()->title('Other notification')->sendToDatabase($otherUser);

    $notification = $otherUser->notifications()->sole();

    Livewire::test(Notifications::class)
        ->dispatch('notificationsClosed', ids: [$notification->getKey()]);

    assertModelExists($notification);
});

it('refreshes the list when the notifications are cleared elsewhere', function (): void {
    asSuperAdmin();

    $user = auth()->user();
    assert($user instanceof User);

    Notification::make()->title('Cleared notification')->sendToDatabase($user);

    $component = Livewire::test(Notifications::class);

    // Only the rendered output shows whether the list was refreshed.
    $countRenderedNotifications = fn (): int => HTMLDocument::createFromString($component->html(), LIBXML_NOERROR)
        ->querySelectorAll('.fi-no-notification-title')
        ->length;

    expect($countRenderedNotifications())->toBe(1);

    $user->notifications()->delete();

    $component->dispatch('databaseNotificationsCleared');

    expect($countRenderedNotifications())->toBe(0);
});
