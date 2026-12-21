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

use AdvisingApp\Ai\Enums\ArtificialIntelligenceTab;
use AdvisingApp\Ai\Filament\Pages\ArtificialIntelligence;
use AdvisingApp\Ai\Filament\Resources\PromptTypes\PromptTypeResource;
use AdvisingApp\Ai\Livewire\PromptTypesTable;
use AdvisingApp\Ai\Livewire\UserAgreementsTable;
use AdvisingApp\Ai\Models\PromptType;
use AdvisingApp\Authorization\Enums\LicenseType;
use AdvisingApp\Consent\Enums\ConsentAgreementType;
use AdvisingApp\Consent\Models\ConsentAgreement;
use App\Enums\NavigationGroup;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Tests\asSuperAdmin;

$getTabLabels = function (Testable $component): array {
    $document = new DOMDocument();
    $document->loadHTML($component->html(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $tabs = (new DOMXPath($document))->query('//*[@role="tab"]');
    assert($tabs !== false);

    $labels = [];

    foreach ($tabs as $tab) {
        $labels[] = trim((string) preg_replace('/\s+/', ' ', $tab->textContent));
    }

    return $labels;
};

it('keeps the navigation label, group and sort of the old cluster', function (): void {
    expect(ArtificialIntelligence::getNavigationLabel())->toBe('Artificial Intelligence')
        ->and(ArtificialIntelligence::getNavigationSort())->toBe(20)
        ->and(ArtificialIntelligence::getNavigationGroup())->toBe(NavigationGroup::Settings);
});

it('shows tabs in the expected order', function () use ($getTabLabels): void {
    actingAs(user(
        licenses: [LicenseType::ConversationalAi],
        permissions: ['settings.view-any'],
    ));

    expect($getTabLabels(Livewire::test(ArtificialIntelligence::class)))
        ->toBe(['User Agreement', 'Prompt Types']);
});

it('renders only the selected tab', function (ArtificialIntelligenceTab $tab, string $visibleTable, array $hiddenTables): void {
    actingAs(user(
        licenses: [LicenseType::ConversationalAi],
        permissions: ['settings.view-any'],
    ));

    $component = Livewire::withQueryParams(['tab' => $tab->value])
        ->test(ArtificialIntelligence::class)
        ->assertSet('activeTab', $tab->value)
        ->assertSeeLivewire($visibleTable);

    foreach ($hiddenTables as $hiddenTable) {
        $component->assertDontSeeLivewire($hiddenTable);
    }
})->with([
    'user agreement' => [ArtificialIntelligenceTab::UserAgreement, UserAgreementsTable::class, [PromptTypesTable::class]],
    'prompt types' => [ArtificialIntelligenceTab::PromptTypes, PromptTypesTable::class, [UserAgreementsTable::class]],
]);

it('opens the first visible tab when the requested tab is unknown', function (): void {
    actingAs(user(
        licenses: [LicenseType::ConversationalAi],
        permissions: ['settings.view-any'],
    ));

    Livewire::withQueryParams(['tab' => 'does-not-exist'])
        ->test(ArtificialIntelligence::class)
        ->assertSet('activeTab', ArtificialIntelligenceTab::UserAgreement->value);
});

it('opens the first visible tab when the requested tab is hidden', function (): void {
    Gate::before(function (User $user, string $ability, array $arguments): ?bool {
        if ($ability !== 'viewAny') {
            return null;
        }

        if (($arguments[0] ?? null) === ConsentAgreement::class) {
            return false;
        }

        return null;
    });

    actingAs(user(
        licenses: [LicenseType::ConversationalAi],
        permissions: ['settings.view-any'],
    ));

    Livewire::withQueryParams(['tab' => ArtificialIntelligenceTab::UserAgreement->value])
        ->test(ArtificialIntelligence::class)
        ->assertSet('activeTab', ArtificialIntelligenceTab::PromptTypes->value);
});

it('returns 403 when no tab is visible', function (): void {
    actingAs(user());

    get(ArtificialIntelligence::getUrl())
        ->assertForbidden();
});

it('returns 403 when the user does not have a conversational ai license', function (): void {
    actingAs(user(permissions: ['settings.view-any']));

    get(ArtificialIntelligence::getUrl())
        ->assertForbidden();
});

describe('old urls', function (): void {
    $oldUrl = fn (string $segment): string => ArtificialIntelligence::getUrl() . "/{$segment}";

    it('redirects old list urls to the matching tab', function (string $segment, ArtificialIntelligenceTab $tab) use ($oldUrl): void {
        actingAs(user(
            licenses: [LicenseType::ConversationalAi],
            permissions: ['settings.view-any'],
        ));

        get($oldUrl($segment))
            ->assertRedirect(ArtificialIntelligence::getUrl(['tab' => $tab->value]));
    })->with([
        'user agreement old segment' => ['consent-agreements', ArtificialIntelligenceTab::UserAgreement],
        'prompt types old segment' => ['prompt-types', ArtificialIntelligenceTab::PromptTypes],
    ]);

    it('preserves prompt types search and sort and translates page on old list url redirects', function () use ($oldUrl): void {
        actingAs(user(
            licenses: [LicenseType::ConversationalAi],
            permissions: ['settings.view-any'],
        ));

        $highestTitlePromptType = PromptType::factory()->create([
            'title' => 'Prompt Type - Zed',
            'description' => 'legacy-filter',
        ]);
        $lowestTitlePromptType = PromptType::factory()->create([
            'title' => 'Prompt Type - Alpha',
            'description' => 'legacy-filter',
        ]);
        $hiddenPromptType = PromptType::factory()->create([
            'title' => 'Prompt Type - Hidden',
            'description' => 'unrelated',
        ]);

        $response = get($oldUrl('prompt-types') . '?search=legacy-filter&sort=title:desc&page=2')
            ->assertRedirect();

        $location = $response->headers->get('Location');
        expect($location)->not->toBeNull();

        parse_str(parse_url((string) $location, PHP_URL_QUERY) ?? '', $query);

        expect($query)->toMatchArray([
            'tab' => ArtificialIntelligenceTab::PromptTypes->value,
            'search' => 'legacy-filter',
            'sort' => 'title:desc',
            'promptTypesPage' => '2',
        ])->and($query)->not->toHaveKey('page');

        Livewire::withQueryParams([
            'search' => 'legacy-filter',
            'sort' => 'title:desc',
        ])
            ->test(PromptTypesTable::class)
            ->assertSet('tableSearch', 'legacy-filter')
            ->assertSet('tableSort', 'title:desc')
            ->assertCanSeeTableRecords([$highestTitlePromptType, $lowestTitlePromptType], inOrder: true)
            ->assertCanNotSeeTableRecords([$hiddenPromptType]);
    });

    it('translates legacy sort and page query parameters for consent agreements redirects', function () use ($oldUrl): void {
        actingAs(user(
            licenses: [LicenseType::ConversationalAi],
            permissions: ['settings.view-any'],
        ));

        $highestIdAgreement = ConsentAgreement::factory()->create([
            'type' => ConsentAgreementType::AzureOpenAI,
        ]);
        $lowestIdAgreement = ConsentAgreement::factory()->create([
            'type' => ConsentAgreementType::AzureOpenAI,
        ]);

        $response = get($oldUrl('consent-agreements') . '?sort=id:desc&page=2')
            ->assertRedirect();

        $location = $response->headers->get('Location');
        expect($location)->not->toBeNull();

        parse_str(parse_url((string) $location, PHP_URL_QUERY) ?? '', $query);

        expect($query)->toMatchArray([
            'tab' => ArtificialIntelligenceTab::UserAgreement->value,
            'agreementSort' => 'id:desc',
            'agreementPage' => '2',
        ])->and($query)->not->toHaveKey('sort')
            ->and($query)->not->toHaveKey('page');

        Livewire::withQueryParams([
            'agreementSort' => 'id:desc',
        ])
            ->test(UserAgreementsTable::class)
            ->assertSet('tableSort', 'id:desc')
            ->assertCanSeeTableRecords([$lowestIdAgreement, $highestIdAgreement], inOrder: true);
    });

    it('redirects old prompt type create, view, and edit urls to the resource pages', function () use ($oldUrl): void {
        actingAs(user(
            licenses: [LicenseType::ConversationalAi],
            permissions: ['settings.view-any', 'settings.create', 'settings.*.view', 'settings.*.update'],
        ));

        $record = PromptType::factory()->create();

        get($oldUrl('prompt-types/create'))
            ->assertRedirect(PromptTypeResource::getUrl('create'));

        get($oldUrl("prompt-types/{$record->getRouteKey()}"))
            ->assertRedirect(PromptTypeResource::getUrl('view', ['record' => $record]));

        get($oldUrl("prompt-types/{$record->getRouteKey()}/edit"))
            ->assertRedirect(PromptTypeResource::getUrl('edit', ['record' => $record]));
    });
});

it('keeps prompt type breadcrumbs and redirects pointed at the prompt types tab', function (): void {
    actingAs(user(
        licenses: [LicenseType::ConversationalAi],
        permissions: ['settings.view-any'],
    ));

    expect(PromptTypeResource::getIndexUrl())
        ->toBe(ArtificialIntelligence::getUrl(['tab' => ArtificialIntelligenceTab::PromptTypes->value]));
});

it('keeps prompt type route pattern active under the page nav item', function (): void {
    expect(ArtificialIntelligence::getNavigationItemActiveRoutePattern())
        ->toBe([
            ArtificialIntelligence::getRouteName(),
            PromptTypeResource::getRouteBaseName() . '.*',
        ]);
});

it('allows super admins to access the page', function (): void {
    asSuperAdmin();

    get(ArtificialIntelligence::getUrl())
        ->assertSuccessful();
});
