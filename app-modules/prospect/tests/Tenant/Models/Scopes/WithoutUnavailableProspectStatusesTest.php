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

use AdvisingApp\Prospect\Database\Seeders\ProspectStatusSeeder;
use AdvisingApp\Prospect\Enums\SystemProspectClassification;
use AdvisingApp\Prospect\Models\ProspectStatus;
use AdvisingApp\Prospect\Models\Scopes\WithoutUnavailableProspectStatuses;

use function Pest\Laravel\seed;
use function Tests\setStudentManagementEnabled;

/**
 * @return array{ProspectStatus, ProspectStatus, ProspectStatus} The system Converted, a custom Converted and a New status.
 */
$seedStatusesForAvailabilityScope = function (): array {
    seed([ProspectStatusSeeder::class]);

    return [
        ProspectStatus::query()
            ->where('classification', SystemProspectClassification::Converted)
            ->firstOrFail(),
        ProspectStatus::factory()->create(['classification' => SystemProspectClassification::Converted]),
        ProspectStatus::factory()->create(['classification' => SystemProspectClassification::New]),
    ];
};

it('excludes Converted statuses while Student Management is off', function () use ($seedStatusesForAvailabilityScope): void {
    [$systemConverted, $customConverted, $newStatus] = $seedStatusesForAvailabilityScope();

    setStudentManagementEnabled(false);

    $ids = ProspectStatus::query()->tap(new WithoutUnavailableProspectStatuses())->pluck('id');

    expect($ids)->toContain($newStatus->getKey())
        ->not->toContain($systemConverted->getKey())
        ->not->toContain($customConverted->getKey());
});

it('keeps only the given Converted status while Student Management is off', function () use ($seedStatusesForAvailabilityScope): void {
    [$systemConverted, $customConverted, $newStatus] = $seedStatusesForAvailabilityScope();

    setStudentManagementEnabled(false);

    $ids = ProspectStatus::query()->tap(new WithoutUnavailableProspectStatuses($customConverted->getKey()))->pluck('id');

    expect($ids)->toContain($newStatus->getKey(), $customConverted->getKey())
        ->not->toContain($systemConverted->getKey());
});

it('returns every status while Student Management is on', function () use ($seedStatusesForAvailabilityScope): void {
    [$systemConverted, $customConverted, $newStatus] = $seedStatusesForAvailabilityScope();

    expect(ProspectStatus::query()->tap(new WithoutUnavailableProspectStatuses())->pluck('id'))
        ->toContain($newStatus->getKey(), $systemConverted->getKey(), $customConverted->getKey());
});

it('composes with other conditions and does not resurrect soft-deleted statuses through the keep id', function () use ($seedStatusesForAvailabilityScope): void {
    [, $customConverted, $newStatus] = $seedStatusesForAvailabilityScope();

    setStudentManagementEnabled(false);

    $customConverted->delete();

    $query = ProspectStatus::query()
        ->tap(new WithoutUnavailableProspectStatuses($customConverted->getKey()))
        ->where('name', $newStatus->name);

    expect($query->pluck('id')->all())->toBe([$newStatus->getKey()])
        ->and(ProspectStatus::query()->tap(new WithoutUnavailableProspectStatuses($customConverted->getKey()))->pluck('id'))
        ->not->toContain($customConverted->getKey());
});
