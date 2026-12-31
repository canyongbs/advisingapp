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

namespace AdvisingApp\Ai\Http\Middleware;

use AdvisingApp\Ai\Actions\CanAccessEmployeeAdvisor;
use AdvisingApp\Ai\Actions\GetAiConsentAgreement;
use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Ai\Support\EmployeeAdvisorTokenAbility;
use AdvisingApp\Authorization\Enums\TokenAbility;
use App\Models\User;
use App\Support\PersonalAccessTokenFinder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates the staff user of an embedded Employee Advisor from the widget's access token,
 * on the `web` guard for this request only, and checks that they may still use the advisor and have
 * accepted the current AI consent agreement.
 */
class EmployeeAdvisorAuthorization
{
    public function __construct(
        protected CanAccessEmployeeAdvisor $canAccessEmployeeAdvisor,
        protected GetAiConsentAgreement $getAiConsentAgreement,
    ) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $advisor = $request->route('advisor');

        if (! $advisor instanceof AiAssistant) {
            return response()->json(status: Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $accessToken = PersonalAccessTokenFinder::find((string) $request->bearerToken());

        // Every reason gets the same response, so that it reveals nothing about the token. The
        // widget responds to a 401 by refreshing its access token.
        if (
            (! $accessToken?->can(TokenAbility::AccessEmployeeAdvisorApi->value))
            || (! $accessToken->can(EmployeeAdvisorTokenAbility::forAdvisor($advisor)))
            || $accessToken->expires_at?->isPast()
            || (! $accessToken->tokenable instanceof User)
        ) {
            return response()->json(['error' => 'Unauthorized'], Response::HTTP_UNAUTHORIZED);
        }

        auth()->guard('web')->setUser($accessToken->tokenable);

        if (! ($this->canAccessEmployeeAdvisor)($advisor)) {
            auth()->guard('web')->forgetUser();

            return response()->json(['error' => 'You do not have access to this advisor.'], Response::HTTP_FORBIDDEN);
        }

        // The widget responds to a 401 by ending the session, since refreshing fails for the same
        // reason. Signing in again then shows the user the agreement.
        if ($accessToken->tokenable->hasNotConsentedTo(($this->getAiConsentAgreement)())) {
            auth()->guard('web')->forgetUser();

            return response()->json(['error' => 'Unauthorized'], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}
