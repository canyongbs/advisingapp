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

namespace AdvisingApp\Ai;

use AdvisingApp\Ai\Enums\ArtificialIntelligenceTab;
use AdvisingApp\Ai\Filament\Pages\ArtificialIntelligence;
use AdvisingApp\Ai\Filament\Resources\PromptTypes\PromptTypeResource;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;

class AiPlugin implements Plugin
{
    public function getId(): string
    {
        return 'ai';
    }

    public function register(Panel $panel): void
    {
        $panel
            ->discoverResources(
                in: __DIR__ . '/Filament/Resources',
                for: 'AdvisingApp\\Ai\\Filament\\Resources'
            )
            ->discoverPages(
                in: __DIR__ . '/Filament/Pages',
                for: 'AdvisingApp\\Ai\\Filament\\Pages'
            )
            ->discoverLivewireComponents(
                in: __DIR__ . '/Livewire',
                for: 'AdvisingApp\\Ai\\Livewire'
            )
            ->authenticatedTenantRoutes(function (): void {
                // These resources used to live in the `ArtificialIntelligence` cluster at
                // `artificial-intelligence/<resource>/...`. These redirects keep bookmarks and
                // links to the old cluster URLs (list, create, view, edit) working after the cluster was removed.
                Route::prefix('artificial-intelligence/prompt-types')
                    ->group(function (): void {
                        Route::get('/', fn (): RedirectResponse => redirect()->to(
                            ArtificialIntelligence::getUrl((function (): array {
                                $query = request()->query();

                                if (is_string($query['page'] ?? null)) {
                                    $query['promptTypesPage'] = $query['page'];
                                    unset($query['page']);
                                }

                                return [
                                    ...$query,
                                    'tab' => ArtificialIntelligenceTab::PromptTypes->value,
                                ];
                            })()),
                        ));

                        Route::get('/create', fn (): RedirectResponse => redirect()->to(
                            PromptTypeResource::getUrl('create', request()->query()),
                        ));

                        Route::get('/{record}', fn (string $record): RedirectResponse => redirect()->to(
                            PromptTypeResource::getUrl('view', [
                                ...request()->query(),
                                'record' => $record,
                            ]),
                        ));

                        Route::get('/{record}/edit', fn (string $record): RedirectResponse => redirect()->to(
                            PromptTypeResource::getUrl('edit', [
                                ...request()->query(),
                                'record' => $record,
                            ]),
                        ));
                    });

                Route::get('artificial-intelligence/consent-agreements', fn (): RedirectResponse => redirect()->to(
                    ArtificialIntelligence::getUrl((function (): array {
                        $query = request()->query();

                        if (is_string($query['sort'] ?? null)) {
                            $query['agreementSort'] = $query['sort'];
                            unset($query['sort']);
                        }

                        if (is_string($query['page'] ?? null)) {
                            $query['agreementPage'] = $query['page'];
                            unset($query['page']);
                        }

                        return [
                            ...$query,
                            'tab' => ArtificialIntelligenceTab::UserAgreement->value,
                        ];
                    })()),
                ));
            });
    }

    public function boot(Panel $panel): void {}
}
