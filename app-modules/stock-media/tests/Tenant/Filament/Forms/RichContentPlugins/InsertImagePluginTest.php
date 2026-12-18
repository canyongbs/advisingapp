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

use AdvisingApp\StockMedia\Enums\StockMediaProvider;
use AdvisingApp\StockMedia\Filament\Forms\RichContentPlugins\InsertImagePlugin;
use AdvisingApp\StockMedia\Settings\StockMediaSettings;
use Illuminate\Support\Facades\Http;

it('offers stock images searched on Pexels when stock media is configured', function (): void {
    app(StockMediaSettings::class)->fill([
        'is_active' => true,
        'provider' => StockMediaProvider::Pexels,
        'pexels_api_key' => 'pexels-api-key',
    ])->save();

    Http::preventStrayRequests();
    Http::fake(['api.pexels.com/*' => Http::response(['page' => 1, 'total_results' => 0, 'photos' => []])]);

    $searchStockImages = InsertImagePlugin::make()->getSearchStockImagesUsing();

    expect($searchStockImages)->not->toBeNull();

    $searchStockImages('campus', 1);

    Http::assertSent(fn ($request): bool => str_starts_with($request->url(), 'https://api.pexels.com/v1/search'));
});

it('does not offer stock images when stock media is not configured', function (): void {
    app(StockMediaSettings::class)->fill([
        'is_active' => false,
        'provider' => StockMediaProvider::Pexels,
        'pexels_api_key' => 'pexels-api-key',
    ])->save();

    expect(InsertImagePlugin::make()->getSearchStockImagesUsing())->toBeNull();
});
