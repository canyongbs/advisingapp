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

use AdvisingApp\Ai\Http\Controllers\Advisors\CompleteResponseController;
use AdvisingApp\Ai\Http\Controllers\Advisors\DownloadImageController;
use AdvisingApp\Ai\Http\Controllers\Advisors\RetryMessageController;
use AdvisingApp\Ai\Http\Controllers\Advisors\SendMessageController;
use AdvisingApp\Ai\Http\Controllers\Advisors\ShowThreadController;
use AdvisingApp\Ai\Http\Controllers\CustomerAdvisors\PreviewAdvisorEmbedController;
use AdvisingApp\Ai\Http\Controllers\EmployeeAdvisors\AcceptEmbedConsentController;
use AdvisingApp\Ai\Http\Controllers\EmployeeAdvisors\AuthorizeEmbedController;
use AdvisingApp\Ai\Http\Controllers\LlamaParseInboundWebhookController;
use AdvisingApp\Ai\Http\Middleware\AuthenticateEmployeeAdvisorEmbedSession;
use AdvisingApp\Ai\Http\Middleware\EnsureEnterpriseAiFeatureIsActive;
use AdvisingApp\Ai\Http\Middleware\LogLlamaParseRequest;
use AdvisingApp\Ai\Http\Middleware\VerifyLlamaParseWebhookSignature;
use App\Http\Middleware\TrimStrings;
use Illuminate\Support\Facades\Route;

Route::post('inbound/webhook/llamaparse', LlamaParseInboundWebhookController::class)
    ->middleware([
        VerifyLlamaParseWebhookSignature::class,
        LogLlamaParseRequest::class,
    ])
    ->withoutMiddleware(TrimStrings::class)
    ->name('inbound.webhook.llamaparse');

Route::middleware(['web', 'auth', EnsureEnterpriseAiFeatureIsActive::class])
    ->name('ai.')
    ->group(function (): void {
        Route::get('ai/advisors/threads/{thread}', ShowThreadController::class)
            ->name('advisors.threads.show');

        Route::post('ai/advisors/threads/{thread}/messages', SendMessageController::class)
            ->name('advisors.threads.messages.send');

        Route::post('ai/advisors/threads/{thread}/messages/retry', RetryMessageController::class)
            ->name('advisors.threads.messages.retry');

        Route::post('ai/advisors/threads/{thread}/messages/complete-response', CompleteResponseController::class)
            ->name('advisors.threads.messages.complete-response');

        Route::post('ai/advisors/threads/{thread}/download-image', DownloadImageController::class)
            ->name('advisors.threads.download-image');

        Route::get('ai/customer-advisors/{advisor}/preview-embed', PreviewAdvisorEmbedController::class)
            ->name('customer-advisors.preview-embed');
    });

// Guests are sent to the login page by the controller, so that they return here once signed in.
// The panel is set up so that these pages use the tenant's colors and dark mode setting.
Route::middleware(['web', 'panel:admin', AuthenticateEmployeeAdvisorEmbedSession::class, EnsureEnterpriseAiFeatureIsActive::class])
    ->name('ai.')
    ->group(function (): void {
        Route::get('ai/employee-advisors/{advisor}/embed/authorize', AuthorizeEmbedController::class)
            ->name('employee-advisors.embed.authorize');

        Route::post('ai/employee-advisors/{advisor}/embed/consent', AcceptEmbedConsentController::class)
            ->name('employee-advisors.embed.consent');
    });
