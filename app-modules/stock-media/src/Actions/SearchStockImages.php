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

namespace AdvisingApp\StockMedia\Actions;

use AdvisingApp\StockMedia\Settings\StockMediaSettings;
use Illuminate\Support\Facades\Http;

class SearchStockImages
{
    protected const int PER_PAGE = 15;

    /**
     * @return array{data: array<array{url: string, preview_url: string, title: ?string}>, current_page: int, last_page: int, total: int}
     */
    public function __invoke(string $search, int $page = 1): array
    {
        $settings = app(StockMediaSettings::class);

        if (blank($search) || (! $settings->isConfigured())) {
            return [
                'data' => [],
                'current_page' => 1,
                'last_page' => 1,
                'total' => 0,
            ];
        }

        $data = Http::withHeader('Authorization', $settings->pexels_api_key)
            ->get('https://api.pexels.com/v1/search', query: [
                'query' => $search,
                'per_page' => static::PER_PAGE,
                'page' => $page,
            ])
            ->throw()
            ->json();

        return [
            'data' => array_map(fn (array $image): array => [
                'url' => $image['src']['large2x'],
                'preview_url' => $image['src']['tiny'],
                'title' => $image['alt'] ?? null,
            ], $data['photos'] ?? []),
            'current_page' => $data['page'] ?? $page,
            'last_page' => max((int) ceil(($data['total_results'] ?? 0) / static::PER_PAGE), 1),
            'total' => $data['total_results'] ?? 0,
        ];
    }
}
