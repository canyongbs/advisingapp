<?php

/*
<COPYRIGHT>

    Copyright © 2016-2027, Canyon GBS Inc. All rights reserved.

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

namespace App\Filament\Widgets\QueueMonitoring\Filters;

use App\Settings\DisplaySettings;
use CanyonGBS\Common\Support\DateParser;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DateTimePicker;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Config;

class CreatedAfterFilter
{
    public static function make(): Filter
    {
        // Defaults to the last day so each render stays in a small, indexed window; clear it to search further back.
        return Filter::make('createdAfter')
            ->schema([
                DateTimePicker::make('value')
                    ->label('After date/time')
                    ->default(CarbonImmutable::now()->subDay()->toDateTimeString()),
            ])
            ->query(function (Builder $query, array $data): Builder {
                // The picker holds its value in the user's display timezone, while created_at is in the app's.
                $createdAfter = DateParser::parse($data['value'] ?? null, timezone: app(DisplaySettings::class)->getTimezone());

                if ($createdAfter === null) {
                    return $query;
                }

                return $query->where('created_at', '>=', $createdAfter->setTimezone(Config::string('app.timezone')));
            })
            ->indicateUsing(function (array $data): ?string {
                $createdAfter = DateParser::parse($data['value'] ?? null);

                if ($createdAfter === null) {
                    return null;
                }

                return 'After ' . $createdAfter->toDayDateTimeString();
            });
    }
}
