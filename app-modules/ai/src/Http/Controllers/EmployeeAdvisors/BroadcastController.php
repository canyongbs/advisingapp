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

namespace AdvisingApp\Ai\Http\Controllers\EmployeeAdvisors;

use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Ai\Models\AiThread;
use App\Models\User;
use Illuminate\Broadcasting\BroadcastController as BaseBroadcastController;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class BroadcastController extends BaseBroadcastController
{
    /**
     * Authorizes the widget to listen to one of the user's threads with this advisor. Any other
     * channel is refused, so that the widget's token cannot be used to listen to the user's
     * other private channels, such as their notifications.
     */
    public function auth(Request $request, AiAssistant $advisor): mixed
    {
        $channelName = $request->input('channel_name');

        if (! is_string($channelName) || ! Str::startsWith($channelName, 'private-advisor-thread-')) {
            throw new AccessDeniedHttpException();
        }

        $threadId = Str::after($channelName, 'private-advisor-thread-');

        if (! Str::isUuid($threadId)) {
            throw new AccessDeniedHttpException();
        }

        $user = auth()->guard('web')->user();

        assert($user instanceof User);

        $isUsersThreadWithAdvisor = AiThread::query()
            ->whereKey($threadId)
            ->whereBelongsTo($advisor, 'assistant')
            ->whereBelongsTo($user, 'user')
            ->exists();

        if (! $isUsersThreadWithAdvisor) {
            throw new AccessDeniedHttpException();
        }

        return $this->authenticate($request);
    }
}
