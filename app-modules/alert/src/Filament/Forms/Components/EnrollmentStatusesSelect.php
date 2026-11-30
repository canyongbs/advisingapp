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

namespace AdvisingApp\Alert\Filament\Forms\Components;

use AdvisingApp\StudentDataModel\Models\Enrollment;
use App\Features\EnrollmentStatusFeature;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\StateCasts\OptionsArrayStateCast;

class EnrollmentStatusesSelect
{
    /**
     * A multi-select of the distinct statuses on the college's enrollments, exactly as the SIS gives them, plus any already selected,
     * so a status that no longer appears on any enrollment can still be seen and removed.
     */
    public static function make(string $name): Select
    {
        return Select::make($name)
            ->multiple()
            // Statuses are kept as strings, as by default a status of digits such as `1` would become an integer.
            ->stateCast(app(OptionsArrayStateCast::class, ['shouldCastToInteger' => false]))
            ->options(fn (?array $state): array => self::getOptions(array_filter($state ?? [], is_string(...))))
            ->dehydrateStateUsing(fn (?array $state): array => array_values($state ?? []))
            ->visible(fn (): bool => EnrollmentStatusFeature::active())
            ->columnSpanFull();
    }

    /**
     * @param array<string> $selectedStatuses
     *
     * @return array<string, string>
     */
    private static function getOptions(array $selectedStatuses): array
    {
        $statuses = Enrollment::query()
            ->whereNotNull('status')
            ->where('status', '!=', '')
            ->distinct()
            ->pluck('status')
            ->merge($selectedStatuses)
            // Compared strictly, as loosely `'01'` and `'1'` would be the same status.
            ->uniqueStrict()
            ->sort(fn (string $first, string $second): int => strnatcasecmp($first, $second))
            ->values()
            ->all();

        return array_combine($statuses, $statuses);
    }
}
