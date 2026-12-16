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

use AdvisingApp\Ai\Filament\Resources\AiAssistants\AiAssistantResource;
use AdvisingApp\Ai\Filament\Resources\AiAssistants\Pages\EmployeeAdvisorEmbed;
use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Authorization\Enums\LicenseType;
use App\Features\EmployeeAdvisorEmbedFeature;
use App\Models\Authenticatable;
use App\Settings\LicenseSettings;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function (): void {
    $settings = app(LicenseSettings::class);
    $settings->data->addons->employeeAdvisors = true;
    $settings->save();

    EmployeeAdvisorEmbedFeature::activate();

    actingAs(user(
        licenses: LicenseType::ConversationalAi,
        permissions: [
            'assistant_custom.view-any',
            'assistant_custom.*.view',
            'assistant_custom.*.update',
        ],
    ));
});

it('can render the embed page', function (): void {
    $assistant = AiAssistant::factory()->create();

    get(AiAssistantResource::getUrl('embed', ['record' => $assistant]))
        ->assertSuccessful();
});

it('displays the embed settings', function (): void {
    $assistant = AiAssistant::factory()->create([
        'is_embed_enabled' => true,
        'authorized_domains' => ['intranet.example.edu'],
    ]);

    Livewire::test(EmployeeAdvisorEmbed::class, ['record' => $assistant->getRouteKey()])
        ->assertSchemaStateSet([
            'is_embed_enabled' => true,
            'authorized_domains' => ['intranet.example.edu'],
        ]);
});

it('can enable embedding with authorized domains', function (): void {
    $assistant = AiAssistant::factory()->create()->refresh();

    expect($assistant->is_embed_enabled)->toBeFalse()
        ->and($assistant->authorized_domains)->toBeNull();

    Livewire::test(EmployeeAdvisorEmbed::class, ['record' => $assistant->getRouteKey()])
        ->fillForm([
            'is_embed_enabled' => true,
            'authorized_domains' => ['intranet.example.edu', 'staff.example.edu'],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $assistant->refresh();

    expect($assistant->is_embed_enabled)->toBeTrue()
        ->and($assistant->authorized_domains)->toBe(['intranet.example.edu', 'staff.example.edu']);
});

it('keeps the authorized domains when embedding is disabled', function (): void {
    $assistant = AiAssistant::factory()->create([
        'is_embed_enabled' => true,
        'authorized_domains' => ['intranet.example.edu'],
    ]);

    Livewire::test(EmployeeAdvisorEmbed::class, ['record' => $assistant->getRouteKey()])
        ->fillForm([
            'is_embed_enabled' => false,
        ])
        ->assertFormFieldHidden('authorized_domains')
        ->call('save')
        ->assertHasNoFormErrors();

    $assistant->refresh();

    expect($assistant->is_embed_enabled)->toBeFalse()
        ->and($assistant->authorized_domains)->toBe(['intranet.example.edu']);
});

it('validates the inputs', function (array $authorizedDomains): void {
    $assistant = AiAssistant::factory()->create();

    Livewire::test(EmployeeAdvisorEmbed::class, ['record' => $assistant->getRouteKey()])
        ->fillForm([
            'is_embed_enabled' => true,
            'authorized_domains' => $authorizedDomains,
        ])
        ->call('save')
        ->assertHasFormErrors(['authorized_domains.0']);
})->with([
    'authorized_domains domain with scheme' => [['https://intranet.example.edu']],
    'authorized_domains domain with path' => [['intranet.example.edu/staff']],
    'authorized_domains not a domain' => [['intranet']],
]);

describe('embed snippet', function (): void {
    beforeEach(function (): void {
        Storage::fake('public');
        Storage::disk('public')->put('widgets/ai/employee-advisors/.vite/manifest.json', json_encode([
            'src/loader.js' => ['file' => 'advising-app-employee-advisor-widget.js'],
            'src/widget.js' => ['file' => 'advising-app-employee-advisor-widget-app-abc123.js'],
        ]));
    });

    it('shows the `embedSnippet` action once embedding has been saved as enabled', function (): void {
        $assistant = AiAssistant::factory()->create();

        Livewire::test(EmployeeAdvisorEmbed::class, ['record' => $assistant->getRouteKey()])
            ->assertActionHidden('embedSnippet')
            ->fillForm(['is_embed_enabled' => true])
            ->assertActionHidden('embedSnippet')
            ->call('save')
            ->assertActionVisible('embedSnippet')
            ->mountAction('embedSnippet')
            ->assertActionMounted('embedSnippet');
    });
});

describe('authorization', function (): void {
    it('denies access to the embed page when the `EmployeeAdvisorEmbedFeature` flag is inactive', function (): void {
        EmployeeAdvisorEmbedFeature::deactivate();

        $assistant = AiAssistant::factory()->create();

        get(AiAssistantResource::getUrl('embed', ['record' => $assistant]))
            ->assertForbidden();
    });

    it('denies access to the embed page for the default advisor', function (): void {
        $assistant = AiAssistant::factory()->create(['is_default' => true]);

        get(AiAssistantResource::getUrl('embed', ['record' => $assistant]))
            ->assertForbidden();
    });

    it('denies access to the embed page without the `assistant_custom.*.update` permission', function (): void {
        actingAs(user(
            licenses: LicenseType::ConversationalAi,
            permissions: [
                'assistant_custom.view-any',
                'assistant_custom.*.view',
            ],
        ));

        $assistant = AiAssistant::factory()->create();

        get(AiAssistantResource::getUrl('embed', ['record' => $assistant]))
            ->assertForbidden();
    });

    it('denies access to the embed page without a Conversational AI license', function (): void {
        actingAs(user(
            permissions: [
                'assistant_custom.view-any',
                'assistant_custom.*.view',
                'assistant_custom.*.update',
            ],
        ));

        $assistant = AiAssistant::factory()->create();

        get(AiAssistantResource::getUrl('embed', ['record' => $assistant]))
            ->assertForbidden();
    });

    it('allows access to the embed page with the `assistant_custom.*.update` permission', function (): void {
        $assistant = AiAssistant::factory()->create();

        get(AiAssistantResource::getUrl('embed', ['record' => $assistant]))
            ->assertSuccessful();
    });

    it('allows a super admin to access the embed page', function (): void {
        actingAs(user(
            licenses: LicenseType::ConversationalAi,
            roles: Authenticatable::SUPER_ADMIN_ROLE,
        ));

        $assistant = AiAssistant::factory()->create();

        get(AiAssistantResource::getUrl('embed', ['record' => $assistant]))
            ->assertSuccessful();
    });
});
