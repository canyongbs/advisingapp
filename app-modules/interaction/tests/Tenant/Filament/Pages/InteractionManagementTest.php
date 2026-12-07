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

use AdvisingApp\Authorization\Enums\LicenseType;
use AdvisingApp\Interaction\Enums\InteractionManagementTab;
use AdvisingApp\Interaction\Filament\Pages\InteractionManagement;
use AdvisingApp\Interaction\Livewire\InteractionDriversTable;
use AdvisingApp\Interaction\Livewire\InteractionInitiativesTable;
use AdvisingApp\Interaction\Livewire\InteractionOutcomesTable;
use AdvisingApp\Interaction\Livewire\InteractionRelationsTable;
use AdvisingApp\Interaction\Livewire\InteractionStatusesTable;
use AdvisingApp\Interaction\Livewire\InteractionTypesTable;
use AdvisingApp\Interaction\Models\InteractionDriver;
use AdvisingApp\Interaction\Models\InteractionInitiative;
use AdvisingApp\Interaction\Models\InteractionOutcome;
use AdvisingApp\Interaction\Models\InteractionRelation;
use AdvisingApp\Interaction\Models\InteractionStatus;
use AdvisingApp\Interaction\Models\InteractionType;
use App\Models\User;
use Illuminate\Support\Str;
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

it('renders the page with the first tab table through the real route', function (): void {
    asSuperAdmin();

    get(InteractionManagement::getUrl())
        ->assertSuccessful()
        ->assertSeeLivewire(InteractionInitiativesTable::class);
});

it('shows the tabs in the order of the previous sub navigation', function () use ($getTabLabels): void {
    $user = User::factory()->licensed(LicenseType::cases())->create();
    $user->givePermissionTo('settings.view-any');

    actingAs($user);

    expect($getTabLabels(Livewire::test(InteractionManagement::class)))
        ->toBe(['Initiatives', 'Drivers', 'Outcomes', 'Relations', 'Statuses', 'Types']);
});

it('opens the requested tab', function (InteractionManagementTab $tab): void {
    asSuperAdmin();

    Livewire::withQueryParams(['tab' => $tab->value])
        ->test(InteractionManagement::class)
        ->assertSet('activeTab', $tab->value);
})->with(InteractionManagementTab::cases());

it('opens the first visible tab when the requested tab is unknown', function (): void {
    asSuperAdmin();

    Livewire::withQueryParams(['tab' => 'does-not-exist'])
        ->test(InteractionManagement::class)
        ->assertSet('activeTab', InteractionManagementTab::Initiatives->value);
});

it('opens the first visible tab when no tab is requested', function (): void {
    asSuperAdmin();

    Livewire::test(InteractionManagement::class)
        ->assertSet('activeTab', InteractionManagementTab::Initiatives->value);
});

it('only renders the selected tab', function (): void {
    asSuperAdmin();

    Livewire::withQueryParams(['tab' => InteractionManagementTab::Drivers->value])
        ->test(InteractionManagement::class)
        ->assertSeeLivewire(InteractionDriversTable::class)
        ->assertDontSeeLivewire(InteractionInitiativesTable::class)
        ->assertDontSeeLivewire(InteractionOutcomesTable::class)
        ->assertDontSeeLivewire(InteractionRelationsTable::class)
        ->assertDontSeeLivewire(InteractionStatusesTable::class)
        ->assertDontSeeLivewire(InteractionTypesTable::class);
});

it('points the resource index URL at the matching tab', function (InteractionManagementTab $tab): void {
    asSuperAdmin();

    expect($tab->getResource()::getIndexUrl())
        ->toBe(InteractionManagement::getUrl(['tab' => $tab->value]));
})->with(InteractionManagementTab::cases());

it('keeps the navigation item active on the resource create and edit routes', function (InteractionManagementTab $tab): void {
    $patterns = InteractionManagement::getNavigationItemActiveRoutePattern();
    $resource = $tab->getResource();

    expect($patterns)->toBeArray()
        ->and(Str::is($patterns, $resource::getRouteBaseName() . '.create'))->toBeTrue()
        ->and(Str::is($patterns, $resource::getRouteBaseName() . '.edit'))->toBeTrue()
        ->and(Str::is($patterns, 'filament.admin.resources.interactions.index'))->toBeFalse();
})->with(InteractionManagementTab::cases());

describe('authorization', function (): void {
    it('denies access to the page without the `settings.view-any` permission', function (): void {
        $user = User::factory()->licensed(LicenseType::cases())->create();

        actingAs($user)
            ->get(InteractionManagement::getUrl())
            ->assertForbidden();
    });

    it('allows access to the page with the `settings.view-any` permission', function (): void {
        $user = User::factory()->licensed(LicenseType::cases())->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user)
            ->get(InteractionManagement::getUrl())
            ->assertSuccessful();
    });

    it('denies access to the page without a CRM license', function (): void {
        $user = User::factory()->create();
        $user->givePermissionTo('settings.view-any');

        actingAs($user)
            ->get(InteractionManagement::getUrl())
            ->assertForbidden();
    });

    it('allows a super admin to access the page', function (): void {
        asSuperAdmin();

        get(InteractionManagement::getUrl())
            ->assertSuccessful();
    });
});

describe('old cluster URLs', function (): void {
    $oldUrl = fn (string $segment): string => InteractionManagement::getUrl() . "/{$segment}";

    $resources = [
        'initiatives' => ['interaction-initiatives', InteractionManagementTab::Initiatives, InteractionInitiative::class],
        'drivers' => ['interaction-drivers', InteractionManagementTab::Drivers, InteractionDriver::class],
        'outcomes' => ['interaction-outcomes', InteractionManagementTab::Outcomes, InteractionOutcome::class],
        'relations' => ['interaction-relations', InteractionManagementTab::Relations, InteractionRelation::class],
        'statuses' => ['interaction-statuses', InteractionManagementTab::Statuses, InteractionStatus::class],
        'types' => ['interaction-types', InteractionManagementTab::Types, InteractionType::class],
    ];

    it('redirects the old list URLs to their tab', function (string $segment, InteractionManagementTab $tab) use ($oldUrl): void {
        asSuperAdmin();

        get($oldUrl($segment))
            ->assertRedirect(InteractionManagement::getUrl(['tab' => $tab->value]));
    })->with(array_map(fn (array $resource): array => array_slice($resource, 0, 2), $resources));

    it('preserves query parameters on old list URL redirects', function () use ($oldUrl): void {
        asSuperAdmin();

        $response = get($oldUrl('interaction-drivers') . '?search=abc')
            ->assertRedirect();

        parse_str(parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY) ?? '', $query);

        expect($query)->toMatchArray(['tab' => InteractionManagementTab::Drivers->value, 'search' => 'abc']);
    });

    it('redirects the old create and edit URLs to the resource pages', function (string $segment, InteractionManagementTab $tab, string $model) use ($oldUrl): void {
        asSuperAdmin();

        $resource = $tab->getResource();
        $record = $model::factory()->create();

        get($oldUrl("{$segment}/create"))
            ->assertRedirect($resource::getUrl('create'));

        get($oldUrl("{$segment}/{$record->getRouteKey()}/edit"))
            ->assertRedirect($resource::getUrl('edit', ['record' => $record]));
    })->with($resources);

    it('preserves query parameters on old create and edit URL redirects', function () use ($oldUrl): void {
        asSuperAdmin();

        $record = InteractionDriver::factory()->create();

        foreach (['interaction-drivers/create', "interaction-drivers/{$record->getRouteKey()}/edit"] as $path) {
            $response = get($oldUrl($path) . '?foo=bar')
                ->assertRedirect();

            parse_str(parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY) ?? '', $query);

            expect($query)->toMatchArray(['foo' => 'bar']);
        }
    });

    it('does not redirect an old view URL', function () use ($oldUrl): void {
        asSuperAdmin();

        $record = InteractionDriver::factory()->create();

        get($oldUrl("interaction-drivers/{$record->getRouteKey()}"))
            ->assertNotFound();
    });
});
