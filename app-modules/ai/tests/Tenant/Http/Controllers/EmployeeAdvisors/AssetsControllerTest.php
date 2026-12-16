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

use AdvisingApp\Ai\Models\AiAssistant;
use App\Features\EmployeeAdvisorEmbedFeature;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\getJson;
use function Pest\Laravel\withHeader;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('widgets/ai/employee-advisors/.vite/manifest.json', json_encode([
        'src/loader.js' => ['file' => 'advising-app-employee-advisor-widget.js'],
        'src/widget.js' => ['file' => 'advising-app-employee-advisor-widget-app-abc123.js'],
    ]));

    withHeader('Origin', 'https://intranet.example.edu');
});

it('returns the URLs the loader needs to start the widget', function (): void {
    $advisor = AiAssistant::factory()->embedEnabled()->create();

    getJson(route('widgets.ai.employee-advisors.api.assets', ['advisor' => $advisor]))
        ->assertSuccessful()
        ->assertExactJson([
            'asset_url' => route('widgets.ai.employee-advisors.asset'),
            'entry' => route('widgets.ai.employee-advisors.api.entry', ['advisor' => $advisor]),
            'js' => route('widgets.ai.employee-advisors.asset', ['file' => 'advising-app-employee-advisor-widget-app-abc123.js']),
        ]);
});

it('is not found when the `EmployeeAdvisorEmbedFeature` flag is inactive', function (): void {
    EmployeeAdvisorEmbedFeature::deactivate();

    getJson(route('widgets.ai.employee-advisors.api.assets', ['advisor' => AiAssistant::factory()->embedEnabled()->create()]))
        ->assertNotFound();
});
