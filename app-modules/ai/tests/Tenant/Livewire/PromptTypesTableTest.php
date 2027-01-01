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

use AdvisingApp\Ai\Filament\Resources\PromptTypes\Pages\EditPromptType;
use AdvisingApp\Ai\Filament\Resources\PromptTypes\PromptTypeResource;
use AdvisingApp\Ai\Livewire\PromptTypesTable;
use AdvisingApp\Ai\Models\Prompt;
use AdvisingApp\Ai\Models\PromptType;
use AdvisingApp\Authorization\Enums\LicenseType;
use App\Models\Authenticatable;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\Events\GateEvaluated;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertNotSoftDeleted;
use function Pest\Laravel\assertSoftDeleted;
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

it('ignores a `page` query parameter left over from another tab on the same page', function () use ($licenses, $permissions): void {
    actingAs(user(
        licenses: $licenses,
        permissions: $permissions,
    ));

    $promptTypes = PromptType::factory()->count(2)->create();

    Livewire::withQueryParams(['page' => 2])
        ->test(PromptTypesTable::class)
        ->assertCanSeeTableRecords($promptTypes);
});

describe('deletion', function () use ($licenses, $permissions): void {
    it('bulk deletes only the selected prompt types that have no prompts and explains why the others were skipped', function () use ($licenses, $permissions): void {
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
            ->selectTableRecords([$deletablePromptType, $protectedPromptType])
            ->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk())
            ->assertNotified(
                Notification::make()
                    ->warning()
                    ->title('Deleted 1 of 2')
                    ->body('<p>One of the selected prompt types is associated with a prompt, so cannot be deleted.</p>')
                    ->persistent()
            );

        assertSoftDeleted($deletablePromptType);
        assertNotSoftDeleted($protectedPromptType);
    });

    it('explains in the singular why a single selected prompt type associated with a prompt cannot be deleted', function () use ($licenses, $permissions): void {
        actingAs(user(
            licenses: $licenses,
            permissions: [...$permissions, 'settings.*.delete']
        ));

        $protectedPromptType = PromptType::factory()->create();

        Prompt::factory()->create([
            'type_id' => $protectedPromptType->getKey(),
        ]);

        Livewire::test(PromptTypesTable::class)
            ->selectTableRecords([$protectedPromptType])
            ->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk())
            ->assertNotified(
                Notification::make()
                    ->danger()
                    ->title('Failed to delete')
                    ->body('<p>The prompt type cannot be deleted because it is associated with a prompt.</p>')
                    ->persistent()
            );

        assertNotSoftDeleted($protectedPromptType);
    });

    it('does not bulk delete a prompt type used by a confidential prompt the user cannot see', function (bool $isAdmin) use ($licenses, $permissions): void {
        actingAs(user(licenses: $licenses));

        $deletablePromptType = PromptType::factory()->create();
        $protectedPromptType = PromptType::factory()->create();

        $confidentialPrompt = Prompt::factory()->create([
            'type_id' => $protectedPromptType->getKey(),
            'is_confidential' => true,
        ]);

        $user = user(
            licenses: $licenses,
            permissions: [...$permissions, 'settings.*.delete']
        );

        if ($isAdmin) {
            $user->assignRole(Authenticatable::SUPER_ADMIN_ROLE);
        }

        actingAs($user);

        expect(Prompt::query()->whereKey($confidentialPrompt->getKey())->exists())->toBe($isAdmin);

        Livewire::test(PromptTypesTable::class)
            ->selectTableRecords([$deletablePromptType, $protectedPromptType])
            ->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk())
            ->assertNotified(
                Notification::make()
                    ->warning()
                    ->title('Deleted 1 of 2')
                    ->body('<p>One of the selected prompt types is associated with a prompt, so cannot be deleted.</p>')
                    ->persistent()
            );

        assertSoftDeleted($deletablePromptType);
        assertNotSoftDeleted($protectedPromptType);
    })->with([
        'non-admin' => false,
        'admin' => true,
    ]);

    it('does not bulk delete a prompt type when a confidential prompt is assigned after authorization', function () use ($licenses, $permissions): void {
        actingAs(user(licenses: $licenses));

        $deletablePromptType = PromptType::factory()->create();
        $protectedPromptType = PromptType::factory()->create();
        $confidentialPrompt = Prompt::factory()->create(['is_confidential' => true]);

        actingAs(user(
            licenses: $licenses,
            permissions: [...$permissions, 'settings.*.delete'],
        ));

        $table = Livewire::test(PromptTypesTable::class)
            ->selectTableRecords([$deletablePromptType, $protectedPromptType]);

        $wasPromptAssigned = false;

        Event::listen(function (GateEvaluated $event) use ($confidentialPrompt, $protectedPromptType, &$wasPromptAssigned): void {
            $record = $event->arguments[0] ?? null;

            if (
                $wasPromptAssigned
                || $event->ability !== 'delete'
                || ! $record instanceof PromptType
                || ! $record->is($protectedPromptType)
            ) {
                return;
            }

            $wasPromptAssigned = true;
            $confidentialPrompt->type()->associate($protectedPromptType);
            $confidentialPrompt->save();
        });

        $table->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk());

        expect($wasPromptAssigned)->toBeTrue();
        assertSoftDeleted($deletablePromptType);
        assertNotSoftDeleted($protectedPromptType);
    });

    it('does not offer single deletion of a prompt type used by a confidential prompt the user cannot see', function () use ($licenses, $permissions): void {
        actingAs(user(licenses: $licenses));

        $protectedPromptType = PromptType::factory()->create();

        Prompt::factory()->create([
            'type_id' => $protectedPromptType->getKey(),
            'is_confidential' => true,
        ]);

        $user = user(
            licenses: $licenses,
            permissions: [...$permissions, 'settings.*.update', 'settings.*.delete']
        );

        actingAs($user);

        Livewire::test(PromptTypesTable::class)
            ->assertActionHidden(TestAction::make(DeleteAction::class)->table($protectedPromptType));

        Livewire::test(EditPromptType::class, ['record' => $protectedPromptType->getRouteKey()])
            ->assertActionHidden(DeleteAction::class);

        expect($user->can('delete', $protectedPromptType->fresh()))->toBeFalse();
    });
});

describe('authorization', function () use ($licenses, $permissions): void {
    it('forbids mounting without a conversational ai license', function () use ($permissions): void {
        actingAs(user(
            permissions: $permissions
        ));

        Livewire::test(PromptTypesTable::class)
            ->assertForbidden();
    });

    it('forbids mounting without the `settings.view-any` permission', function () use ($licenses): void {
        actingAs(user(
            licenses: $licenses,
        ));

        Livewire::test(PromptTypesTable::class)
            ->assertForbidden();
    });

    it('hides the bulk delete action from a user without the delete permission', function () use ($licenses, $permissions): void {
        actingAs(user(
            licenses: $licenses,
            permissions: $permissions
        ));

        PromptType::factory()->count(2)->create();

        Livewire::test(PromptTypesTable::class)
            ->assertSuccessful()
            ->assertActionHidden(TestAction::make(DeleteBulkAction::class)->table()->bulk());
    });

    it('shows the bulk delete action to a user with the delete permission', function () use ($licenses, $permissions): void {
        actingAs(user(
            licenses: $licenses,
            permissions: [...$permissions, 'settings.*.delete']
        ));

        PromptType::factory()->count(2)->create();

        Livewire::test(PromptTypesTable::class)
            ->assertSuccessful()
            ->assertActionVisible(TestAction::make(DeleteBulkAction::class)->table()->bulk());
    });

    it('shows the view action but hides create, edit, and delete for a view-only user', function () use ($licenses): void {
        actingAs(user(
            licenses: $licenses,
            permissions: ['settings.view-any', 'settings.*.view'],
        ));

        $promptType = PromptType::factory()->create();

        Livewire::test(PromptTypesTable::class)
            ->assertActionHidden(TestAction::make(CreateAction::class)->table())
            ->assertActionVisible(TestAction::make(ViewAction::class)->table($promptType))
            ->assertActionHidden(TestAction::make(EditAction::class)->table($promptType))
            ->assertActionHidden(TestAction::make(DeleteAction::class)->table($promptType));
    });

    it('shows create, view, edit, and delete actions for a user with matching permissions', function () use ($licenses): void {
        actingAs(user(
            licenses: $licenses,
            permissions: ['settings.view-any', 'settings.create', 'settings.*.view', 'settings.*.update', 'settings.*.delete'],
        ));

        $promptType = PromptType::factory()->create();

        Livewire::test(PromptTypesTable::class)
            ->assertActionVisible(TestAction::make(CreateAction::class)->table())
            ->assertActionVisible(TestAction::make(ViewAction::class)->table($promptType))
            ->assertActionVisible(TestAction::make(EditAction::class)->table($promptType))
            ->assertActionVisible(TestAction::make(DeleteAction::class)->table($promptType));
    });

    it('rejects create and edit page access and delete abilities for a view-only user', function () use ($licenses): void {
        $user = user(
            licenses: $licenses,
            permissions: ['settings.view-any', 'settings.*.view'],
        );

        actingAs($user);

        $promptType = PromptType::factory()->create();

        get(PromptTypeResource::getUrl('create'))->assertForbidden();
        get(PromptTypeResource::getUrl('edit', ['record' => $promptType]))->assertForbidden();

        expect($user->can('deleteAny', PromptType::class))->toBeFalse()
            ->and($user->can('delete', $promptType))->toBeFalse();
    });
});
