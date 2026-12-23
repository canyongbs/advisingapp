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
use AdvisingApp\Ai\Filament\Resources\PromptTypes\Pages\EditPromptType;
use AdvisingApp\Ai\Filament\Resources\PromptTypes\PromptTypeResource;
use AdvisingApp\Ai\Models\PromptType;
use AdvisingApp\Authorization\Enums\LicenseType;
use Filament\Actions\DeleteAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\get;
use function PHPUnit\Framework\assertNotNull;

/** @var array<LicenseType> $licenses */
$licenses = [
    LicenseType::ConversationalAi,
];

$permissions = [
    'settings.view-any',
    'settings.create',
    'settings.*.view',
    'settings.*.update',
    'settings.*.delete',
];

it('cannot render without a license', function () use ($permissions): void {
    actingAs(user(
        permissions: $permissions
    ));

    $record = PromptType::factory()->create();

    get(PromptTypeResource::getUrl('edit', [
        'record' => $record->getRouteKey(),
    ]))
        ->assertForbidden();
});

it('cannot render without permissions', function () use ($licenses): void {
    actingAs(user(
        licenses: $licenses,
    ));

    $record = PromptType::factory()->create();

    get(PromptTypeResource::getUrl('edit', [
        'record' => $record->getRouteKey(),
    ]))
        ->assertForbidden();
});

it('can render', function () use ($licenses, $permissions): void {
    actingAs(user(
        licenses: $licenses,
        permissions: $permissions
    ));

    $record = PromptType::factory()->create();

    get(PromptTypeResource::getUrl('edit', [
        'record' => $record->getRouteKey(),
    ]))
        ->assertSuccessful();
});

it('can edit a record', function () use ($licenses, $permissions): void {
    actingAs(user(
        licenses: $licenses,
        permissions: $permissions
    ));

    $record = PromptType::factory()->make();

    Livewire::test(EditPromptType::class, [
        'record' => PromptType::factory()->create()->getRouteKey(),
    ])
        ->assertSuccessful()
        ->fillForm($record->toArray())
        ->call('save')
        ->assertHasNoFormErrors();

    assertDatabaseCount(PromptType::class, 1);

    assertDatabaseHas(PromptType::class, $record->toArray());
});

it('can delete a record', function () use ($licenses, $permissions): void {
    actingAs(user(
        licenses: $licenses,
        permissions: $permissions
    ));

    $record = PromptType::factory()->create();

    assertDatabaseCount(PromptType::class, 1);

    assertDatabaseHas(PromptType::class, $record->toArray());

    Livewire::test(EditPromptType::class, [
        'record' => $record->getRouteKey(),
    ])
        ->assertSuccessful()
        ->assertActionExists(DeleteAction::class)
        ->assertActionEnabled(DeleteAction::class)
        ->callAction(DeleteAction::class)
        ->assertRedirect(ArtificialIntelligence::getUrl(['tab' => ArtificialIntelligenceTab::PromptTypes->value]));

    // TODO: Bring back when we propagate soft deletes
    //assertDatabaseCount(PromptType::class, 0);

    assertNotNull($record->refresh()->deleted_at);
});

it('prevents editing a prompt type with a case-insensitively duplicate title', function () use ($licenses, $permissions): void {
    actingAs(user(
        licenses: $licenses,
        permissions: $permissions
    ));

    $record = PromptType::factory()->create(['title' => 'First Title']);
    PromptType::factory()->create(['title' => 'Second Title']);

    Livewire::test(EditPromptType::class, [
        'record' => $record->getRouteKey(),
    ])
        ->fillForm(['title' => 'second title'])
        ->call('save')
        ->assertHasFormErrors(['title' => 'unique']);
});

it('allows reusing the title of a soft-deleted prompt type', function () use ($licenses, $permissions): void {
    actingAs(user(
        licenses: $licenses,
        permissions: $permissions
    ));

    $record = PromptType::factory()->create(['title' => 'Active Title']);
    PromptType::factory()->create(['title' => 'Archived Title'])->delete();

    Livewire::test(EditPromptType::class, [
        'record' => $record->getRouteKey(),
    ])
        ->fillForm(['title' => 'archived title'])
        ->call('save')
        ->assertHasNoFormErrors();

    assertDatabaseHas(PromptType::class, [
        'id' => $record->id,
        'title' => 'archived title',
    ]);
});
