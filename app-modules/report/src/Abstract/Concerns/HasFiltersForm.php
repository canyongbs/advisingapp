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

namespace AdvisingApp\Report\Abstract\Concerns;

use AdvisingApp\Report\Abstract\Contracts\HasGroupModel;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm as ConcernsHasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

trait HasFiltersForm
{
    use ConcernsHasFiltersForm;

    /**
     * Filament only resolves actions from schemas it has discovered by name, and `bootedHasFiltersForm()` caches
     * this form without discovering it, so the actions inside it (the population actions) could not be mounted.
     */
    public function mountHasFiltersForm(): void
    {
        if (! in_array('filtersForm', $this->discoveredSchemaNames, strict: true)) {
            $this->discoveredSchemaNames[] = 'filtersForm';
        }
    }

    public function filtersForm(Schema $schema): Schema
    {
        $heading = null;

        $components = [
            Section::make()
                ->schema([
                    DatePicker::make('startDate')
                        ->maxDate(fn (Get $get): mixed => $get('endDate') ?: now())
                        ->afterStateUpdated(function (callable $set, mixed $state, Get $get): void {
                            if (blank($get('endDate')) && filled($state)) {
                                $set('endDate', $state);
                            }
                        }),
                    DatePicker::make('endDate')
                        ->minDate(fn (Get $get): mixed => $get('startDate') ?: now())
                        ->maxDate(now())
                        ->afterStateUpdated(function (callable $set, mixed $state, Get $get): void {
                            if (blank($get('startDate')) && filled($state)) {
                                $set('startDate', $state);
                            }
                        }),
                ])
                ->heading($heading)
                ->columns(2),
        ];

        if ($this instanceof HasGroupModel && method_exists($this, 'getPopulationFilterSection')) {
            $components[] = $this->getPopulationFilterSection();
        }

        return $schema->components($components);
    }

    /**
     * The filters passed to each widget via the reactive `pageFilters` property.
     *
     * This augments the dashboard filters form state with the current population selection so
     * that widgets can filter their query by the selected saved group or live filter.
     *
     * @return array<string, mixed>
     */
    public function getPageFilters(): array
    {
        $filters = $this->filters ?? [];

        if ($this instanceof HasGroupModel && method_exists($this, 'getPopulationPayload')) {
            $filters['population'] = $this->getPopulationPayload();
        }

        return $filters;
    }

    /**
     * Mirrors the configuration Filament's `getFiltersForm()` applies before calling `filtersForm()`.
     *
     * Rehydrating an action mounted from inside the filters form (the population actions) resolves
     * the schema through `cacheSchema('filtersForm')` before `bootedHasFiltersForm()` runs. That path
     * skips `getFiltersForm()` and only applies this hook, so without it the cached form loses its
     * `filters` state path and the date pickers stop binding to the filters until the page reloads.
     */
    protected function defaultFiltersForm(Schema $schema): Schema
    {
        return $schema
            ->columns([
                'md' => 2,
                'xl' => 3,
                '2xl' => 4,
            ])
            ->extraAttributes(['wire:partial' => 'table-filters-form'])
            ->live()
            ->statePath('filters');
    }
}
