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

use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Ai\Models\Scopes\AiAssistantConfidentialScope;
use App\Features\EmployeeAdvisorEmbedFeature;
use Closure;
use Fruitcake\Cors\CorsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Symfony\Component\HttpFoundation\Response;

class EmployeeAdvisorWidgetCors
{
    public function __construct(
        protected CorsService $cors,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Until the flag is active, the `authorized_domains` column may not exist yet, and preflight
        // requests must keep failing with the 404 returned by the routes.
        if (! EmployeeAdvisorEmbedFeature::active()) {
            return $response;
        }

        $requestingUrlHeader = $request->headers->get('origin') ?? $request->headers->get('referer');

        if (! $requestingUrlHeader || parse_url($requestingUrlHeader, PHP_URL_SCHEME) !== 'https') {
            return $response;
        }

        $appRootDomain = parse_url(Config::string('app.url'), PHP_URL_HOST);
        $requestingUrlHost = parse_url($requestingUrlHeader, PHP_URL_HOST);

        // The request may have authenticated a user by now, so the confidential scope must not hide advisors here.
        $isAllowed = AiAssistant::query()
            ->withoutGlobalScope(AiAssistantConfidentialScope::class)
            ->whereJsonContains('authorized_domains', $requestingUrlHost)
            ->exists();

        if (
            $requestingUrlHost !== $appRootDomain &&
            ! $isAllowed
        ) {
            return $response;
        }

        $this->cors->setOptions([
            'allowedOrigins' => [$requestingUrlHeader],
            'allowedHeaders' => ['*'],
            'allowedMethods' => ['GET', 'POST', 'OPTIONS'],
            'supportsCredentials' => true,
        ]);

        if ($this->cors->isPreflightRequest($request)) {
            $response = $this->cors->handlePreflightRequest($request);

            $this->cors->varyHeader($response, 'Access-Control-Request-Method');

            return $response;
        }

        if ($request->getMethod() === 'OPTIONS') {
            $this->cors->varyHeader($response, 'Access-Control-Request-Method');
        }

        return $this->cors->addActualRequestHeaders($response, $request);
    }
}
