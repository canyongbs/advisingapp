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

namespace AdvisingApp\Notification\Models\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notification;

/**
 * @phpstan-require-extends Model
 *
 * @mixin Model
 */
interface CanBeNotified
{
    /**
     * @param mixed $instance
     *
     * @return void
     */
    public function notify($instance);

    /**
     * @param mixed $instance
     * @param array<int, string>|null $channels
     *
     * @return void
     */
    public function notifyNow($instance, ?array $channels = null);

    /**
     * @param string $driver
     * @param Notification|null $notification
     *
     * @return mixed
     */
    public function routeNotificationFor($driver, $notification = null);

    /**
     * @return MorphMany<DatabaseNotification, covariant Model>
     */
    public function notifications();

    /**
     * @return MorphMany<DatabaseNotification, covariant Model>
     */
    public function readNotifications();

    /**
     * @return MorphMany<DatabaseNotification, covariant Model>
     */
    public function unreadNotifications();

    public function canReceiveEmail(): bool;

    public function canReceiveSms(): bool;
}
