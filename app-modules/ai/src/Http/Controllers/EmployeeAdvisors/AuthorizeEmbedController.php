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

use AdvisingApp\Ai\Actions\CanAccessEmployeeAdvisor;
use AdvisingApp\Ai\Actions\IssueEmployeeAdvisorEmbedTokens;
use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Ai\Support\EmployeeAdvisorRefreshTokenCookie;
use App\Features\EmployeeAdvisorEmbedFeature;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AuthorizeEmbedController
{
    public function __invoke(
        Request $request,
        AiAssistant $advisor,
        CanAccessEmployeeAdvisor $canAccessEmployeeAdvisor,
        IssueEmployeeAdvisorEmbedTokens $issueEmployeeAdvisorEmbedTokens,
    ): Response | RedirectResponse {
        abort_unless(EmployeeAdvisorEmbedFeature::active(), 404);

        $user = auth()->guard('web')->user();

        if (! $user instanceof User) {
            // Going straight to the login page keeps this page as the intended URL. The `auth`
            // middleware would redirect to the dashboard first, which replaces the intended URL.
            return redirect()->guest(Filament::getLoginUrl());
        }

        $targetOrigin = $this->resolveTargetOrigin($request, $advisor);

        if (blank($targetOrigin)) {
            return $this->respond($advisor, error: 'This website is not authorized to embed this advisor.');
        }

        if (! $advisor->canBeEmbedded()) {
            return $this->respond($advisor, $targetOrigin, error: 'Embedding is not enabled for this advisor.');
        }

        if (! $canAccessEmployeeAdvisor($advisor)) {
            return $this->respond($advisor, $targetOrigin, error: 'You do not have access to this advisor.');
        }

        $tokens = $issueEmployeeAdvisorEmbedTokens($user);

        return $this->respond($advisor, $targetOrigin, accessToken: $tokens['access_token']->plainTextToken)
            ->withCookie(EmployeeAdvisorRefreshTokenCookie::make($tokens['refresh_token']));
    }

    protected function resolveTargetOrigin(Request $request, AiAssistant $advisor): ?string
    {
        $origin = $request->query('origin');

        if (! is_string($origin)) {
            return null;
        }

        $scheme = parse_url($origin, PHP_URL_SCHEME);
        $host = parse_url($origin, PHP_URL_HOST);
        $port = parse_url($origin, PHP_URL_PORT);

        if (! in_array($scheme, ['http', 'https'], strict: true) || ! is_string($host)) {
            return null;
        }

        if (! $advisor->isAuthorizedEmbedDomain($host)) {
            return null;
        }

        return "{$scheme}://{$host}" . ($port ? ":{$port}" : '');
    }

    protected function respond(AiAssistant $advisor, ?string $targetOrigin = null, ?string $accessToken = null, ?string $error = null): Response
    {
        return response()->view(
            'ai::employee-advisor-embed-authorization',
            [
                'advisor' => $advisor,
                'targetOrigin' => $targetOrigin,
                'accessToken' => $accessToken,
                'error' => $error,
            ],
            $error ? 403 : 200,
        );
    }
}
