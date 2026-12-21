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

namespace AdvisingApp\Portal\Http\Controllers\ResourceHub;

use AdvisingApp\StudentDataModel\Models\Contracts\Educatable;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Http\Controllers\Controller;
use App\Support\PersonalAccessTokenFinder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

class ResourceHubPortalLogoutController extends Controller
{
    public function __invoke(Request $request)
    {
        // Resolve the portal token directly rather than through the Sanctum guard, which would
        // otherwise return an ambient first-party session user (e.g. a logged-in admin) instead.
        $accessToken = PersonalAccessTokenFinder::find((string) $request->bearerToken());

        $user = $accessToken?->tokenable;

        if (! ($user instanceof Educatable)) {
            return response()->json([
                'success' => false,
            ]);
        }

        PersonalAccessToken::query()
            ->where('tokenable_type', $user->getMorphClass())
            ->where('tokenable_id', $user->getKey())
            ->where('name', 'resource-hub-portal-access-token')
            ->delete();

        $guard = $user instanceof Student ? 'student' : 'prospect';
        Auth::guard($guard)->logout();

        return response()->json([
            'success' => true,
            'redirect_url' => route('portal.resource-hub.show'),
        ]);
    }
}
