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

use AdvisingApp\StockMedia\Actions\SearchStockImages;
use AdvisingApp\StockMedia\Enums\StockMediaProvider;
use AdvisingApp\StockMedia\Settings\StockMediaSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    app(StockMediaSettings::class)->fill([
        'is_active' => true,
        'provider' => StockMediaProvider::Pexels,
        'pexels_api_key' => 'pexels-api-key',
    ])->save();

    Http::preventStrayRequests();
});

it('searches Pexels and returns the page of images', function (): void {
    Http::fake(['api.pexels.com/*' => Http::response([
        'page' => 2,
        'total_results' => 31,
        'photos' => [[
            'alt' => 'Students on a campus lawn',
            'src' => [
                'large2x' => 'https://images.pexels.com/photos/1/large2x.jpg',
                'tiny' => 'https://images.pexels.com/photos/1/tiny.jpg',
            ],
        ]],
    ])]);

    expect(app(SearchStockImages::class)('campus', 2))->toBe([
        'data' => [[
            'url' => 'https://images.pexels.com/photos/1/large2x.jpg',
            'preview_url' => 'https://images.pexels.com/photos/1/tiny.jpg',
            'title' => 'Students on a campus lawn',
        ]],
        'current_page' => 2,
        'last_page' => 3,
        'total' => 31,
    ]);

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'pexels-api-key')
        && ($request['query'] === 'campus')
        && ((int) $request['page'] === 2));
});

it('does not search Pexels', function (bool $isStockMediaActive, string $search): void {
    Http::fake();

    app(StockMediaSettings::class)->fill(['is_active' => $isStockMediaActive])->save();

    expect(app(SearchStockImages::class)($search))->toBe([
        'data' => [],
        'current_page' => 1,
        'last_page' => 1,
        'total' => 0,
    ]);

    Http::assertNothingSent();
})->with([
    'without a search' => [true, ''],
    'when stock media is not configured' => [false, 'campus'],
]);

it('throws when Pexels fails', function (): void {
    Http::fake(['api.pexels.com/*' => Http::response(status: 500)]);

    app(SearchStockImages::class)('campus');
})->throws(RequestException::class);
