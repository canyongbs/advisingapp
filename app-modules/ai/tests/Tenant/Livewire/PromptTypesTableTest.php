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
use AdvisingApp\Ai\Filament\Resources\PromptTypes\PromptTypeResource;
use AdvisingApp\Ai\Livewire\PromptTypesTable;
use AdvisingApp\Ai\Models\Prompt;
use AdvisingApp\Ai\Models\PromptType;
use AdvisingApp\Authorization\Enums\LicenseType;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Filament\Actions\ViewAction;
use Filament\Support\Authorization\DenyResponse;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\get;

/** @var array<LicenseType> $licenses */
$licenses = [
    LicenseType::ConversationalAi,
];

$permissions = [
    'settings.view-any',
    'settings.create',
    'settings.*.view',
];

it('cannot render without a license', function () use ($permissions): void {
    actingAs(user(
        permissions: $permissions
    ));

    get(ArtificialIntelligence::getUrl(['tab' => ArtificialIntelligenceTab::PromptTypes->value]))
        ->assertForbidden();
});

it('cannot render without permissions', function () use ($licenses): void {
    actingAs(user(
        licenses: $licenses,
    ));

    get(ArtificialIntelligence::getUrl(['tab' => ArtificialIntelligenceTab::PromptTypes->value]))
        ->assertForbidden();
});

it('can render', function () use ($licenses, $permissions): void {
    actingAs(user(
        licenses: $licenses,
        permissions: $permissions
    ));

    get(ArtificialIntelligence::getUrl(['tab' => ArtificialIntelligenceTab::PromptTypes->value]))
        ->assertSuccessful();
});

it('can list records', function () use ($licenses, $permissions): void {
    actingAs(user(
        licenses: $licenses,
        permissions: $permissions
    ));

    assertDatabaseCount(PromptType::class, 0);

    $records = PromptType::factory()->count(10)->create();

    assertDatabaseCount(PromptType::class, $records->count());

    Livewire::test(PromptTypesTable::class)
        ->set('tableRecordsPerPage', 10)
        ->assertSuccessful()
        ->assertCountTableRecords($records->count())
        ->assertCanSeeTableRecords($records);
});

it('links each prompt type row to its view page, or its edit page when it cannot be viewed', function () use ($licenses): void {
    $promptType = PromptType::factory()->create();

    $user = user(
        licenses: $licenses,
        permissions: ['settings.view-any', 'settings.*.view'],
    );

    actingAs($user);

    expect(Livewire::test(PromptTypesTable::class)->instance()->getTable()->getRecordUrl($promptType))
        ->toBe(PromptTypeResource::getUrl('view', ['record' => $promptType]));

    $user->revokePermissionTo('settings.*.view');
    $user->givePermissionTo('settings.*.update');

    expect(Livewire::test(PromptTypesTable::class)->instance()->getTable()->getRecordUrl($promptType))
        ->toBe(PromptTypeResource::getUrl('edit', ['record' => $promptType]));
});

it('hides the bulk delete action from a user without the delete permission', function () use ($licenses, $permissions): void {
    actingAs(user(
        licenses: $licenses,
        permissions: $permissions
    ));

    PromptType::factory()->count(2)->create();

    Livewire::test(PromptTypesTable::class)
        ->assertSuccessful()
        ->assertTableBulkActionHidden(DeleteBulkAction::class);
});

it('shows the bulk delete action to a user with the delete permission', function () use ($licenses, $permissions): void {
    actingAs(user(
        licenses: $licenses,
        permissions: [...$permissions, 'settings.*.delete']
    ));

    PromptType::factory()->count(2)->create();

    Livewire::test(PromptTypesTable::class)
        ->assertSuccessful()
        ->assertTableBulkActionVisible(DeleteBulkAction::class);
});

it('bulk deletes only prompt types allowed by policy when selected with protected records', function () use ($licenses, $permissions): void {
    actingAs(user(
        licenses: $licenses,
        permissions: [...$permissions, 'settings.*.delete']
    ));

    $deletablePromptType = PromptType::factory()->create();
    $protectedPromptType = PromptType::factory()->create();

    Prompt::factory()->create([
        'type_id' => $protectedPromptType->getKey(),
    ]);

    Livewire::test(PromptTypesTable::class)
        ->callTableBulkAction(DeleteBulkAction::class, [$deletablePromptType, $protectedPromptType]);

    $deletePolicyResponse = Gate::forUser(auth()->user())->inspect('delete', $protectedPromptType);

    assert($deletePolicyResponse instanceof DenyResponse);

    expect($deletePolicyResponse->message(1, 2))
        ->toBe('1 of the selected prompt types are associated with prompts, so cannot be deleted.');

    expect(PromptType::query()->whereKey($deletablePromptType->getKey())->exists())
        ->toBeFalse()
        ->and(PromptType::query()->whereKey($protectedPromptType->getKey())->exists())
        ->toBeTrue();
});

it('shows the view action but hides create, edit, and delete for a view-only user', function () use ($licenses): void {
    $viewOnlyPermissions = [
        'settings.view-any',
        'settings.*.view',
    ];

    actingAs(user(
        licenses: $licenses,
        permissions: $viewOnlyPermissions,
    ));

    $promptType = PromptType::factory()->create();

    Livewire::test(PromptTypesTable::class)
        ->assertActionHidden(TestAction::make(CreateAction::class)->table())
        ->assertActionVisible(TestAction::make(ViewAction::class)->table($promptType))
        ->assertActionHidden(TestAction::make(EditAction::class)->table($promptType))
        ->assertActionHidden(TestAction::make(DeleteAction::class)->table($promptType));
});

it('rejects create and delete actions for a view-only user', function () use ($licenses): void {
    $viewOnlyPermissions = [
        'settings.view-any',
        'settings.*.view',
    ];

    actingAs(user(
        licenses: $licenses,
        permissions: $viewOnlyPermissions,
    ));

    $promptType = PromptType::factory()->create();

    get(PromptTypeResource::getUrl('create'))
        ->assertForbidden();

    Livewire::test(PromptTypesTable::class)
        ->mountAction(TestAction::make(DeleteAction::class)->table($promptType))
        ->assertActionNotMounted(TestAction::make(DeleteAction::class)->table($promptType));
    expect(PromptType::query()->whereKey($promptType->getKey())->exists())->toBeTrue();
});
