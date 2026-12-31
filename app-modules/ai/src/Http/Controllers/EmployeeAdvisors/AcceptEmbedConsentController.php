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

use AdvisingApp\Ai\Actions\AcceptAiConsentAgreement;
use AdvisingApp\Ai\Actions\CanAccessEmployeeAdvisor;
use AdvisingApp\Ai\Models\AiAssistant;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Accepts the AI consent agreement shown in the sign-in popup, then returns to the authorize page.
 * That page issues the sign-in code, or explains why the user cannot use the advisor.
 */
class AcceptEmbedConsentController
{
    public function __invoke(
        Request $request,
        AiAssistant $advisor,
        CanAccessEmployeeAdvisor $canAccessEmployeeAdvisor,
        AcceptAiConsentAgreement $acceptAiConsentAgreement,
    ): RedirectResponse {
        $data = $request->validate([
            'origin' => ['required', 'string'],
            'is_agreed' => ['accepted'],
        ], [
            'is_agreed.accepted' => 'You must agree to the terms and conditions to continue.',
        ]);

        $user = auth()->guard('web')->user();

        if (
            $user instanceof User
            && $advisor->isAuthorizedEmbedOrigin($data['origin'])
            && $advisor->canBeEmbedded()
            && $canAccessEmployeeAdvisor($advisor)
        ) {
            $acceptAiConsentAgreement($user);
        }

        return redirect()->route('ai.employee-advisors.embed.authorize', [
            'advisor' => $advisor,
            'origin' => $data['origin'],
        ]);
    }
}
