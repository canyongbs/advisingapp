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

use AdvisingApp\Authorization\Enums\LicenseType;
use AdvisingApp\Concern\Enums\SystemConcernStatusClassification;
use AdvisingApp\Concern\Models\Concern;
use AdvisingApp\Concern\Models\ConcernStatus;
use AdvisingApp\Group\Actions\TranslateGroupFilters;
use AdvisingApp\Group\Enums\GroupModel;
use AdvisingApp\Group\Models\Group;
use AdvisingApp\Notification\Models\Subscription;
use AdvisingApp\Organization\Models\Organization;
use AdvisingApp\Prospect\Enums\SystemProspectClassification;
use AdvisingApp\Prospect\Filament\Resources\Prospects\Pages\ListProspects;
use AdvisingApp\Prospect\Filament\Resources\Prospects\ProspectResource;
use AdvisingApp\Prospect\Filament\Resources\Prospects\Tables\ProspectsTable;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\Prospect\Models\ProspectSource;
use AdvisingApp\Prospect\Models\ProspectStatus;
use AdvisingApp\Prospect\Tests\Tenant\Prospect\RequestFactories\EditProspectRequestFactory;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Models\User;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Filament\QueryBuilder\Constraints\Constraint;
use Filament\QueryBuilder\Constraints\RelationshipConstraint\Operators\IsRelatedToOperator;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Tests\asSuperAdmin;
use function Tests\setOrganizationSupportEnabled;
use function Tests\setProspectManagementEnabled;
use function Tests\setStudentManagementEnabled;

// TODO: Write ListProspects page test
//test('The correct details are displayed on the ListProspects page', function () {});

// TODO: Sorting and Searching tests

it('can update a prospect from the list edit slide-over', function (): void {
    asSuperAdmin();

    $prospect = Prospect::factory()->create(['preferred' => 'Original']);
    $request = EditProspectRequestFactory::new()->state(['preferred' => 'Updated'])->create();

    Livewire::test(ListProspects::class)
        ->assertActionExists(TestAction::make('edit')->table($prospect), fn (EditAction $action): bool => $action->isModalSlideOver() && blank($action->getUrl()))
        ->mountAction(TestAction::make('edit')->table($prospect))
        ->assertSchemaStateSet(['preferred' => 'Original'])
        ->fillForm($request)
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified()
        ->assertNoRedirect();

    expect($prospect->refresh())->preferred->toBe('Updated');
});

it('does not allow choosing a converted status from the list edit slide-over while student management is off', function (): void {
    asSuperAdmin();
    setStudentManagementEnabled(false);

    $converted = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::Converted]);
    $prospect = Prospect::factory()
        ->for(ProspectStatus::factory()->create(['classification' => SystemProspectClassification::New]), 'status')
        ->create();
    $originalStatusId = $prospect->status_id;

    Livewire::test(ListProspects::class)
        ->mountAction(TestAction::make('edit')->table($prospect))
        ->fillForm(['status_id' => $converted->getKey()])
        ->callMountedAction()
        ->assertHasFormErrors(['status_id']);

    expect($prospect->refresh()->status_id)->toBe($originalStatusId);
});

// Permission Tests

it('does not allow editing a prospect from the list without update permission', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();
    $user->givePermissionTo('prospect.view-any');

    actingAs($user);

    $prospect = Prospect::factory()->create();

    Livewire::test(ListProspects::class)
        ->assertActionHidden(TestAction::make('edit')->table($prospect))
        ->call('mountAction', 'edit', [], ['table' => true, 'recordKey' => $prospect->getKey()])
        ->assertActionNotMounted();
});

test('ListProspects is gated with proper access control', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    actingAs($user)
        ->get(
            ProspectResource::getUrl('index')
        )->assertForbidden();

    $user->givePermissionTo('prospect.view-any');

    actingAs($user)
        ->get(
            ProspectResource::getUrl('index')
        )->assertSuccessful();
});

test('ListProspects can bulk update characteristics', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    $user->givePermissionTo('prospect.view-any');

    actingAs($user);

    $prospects = Prospect::factory()->count(3)->create();

    $component = Livewire::test(ListProspects::class);

    $component->assertCanSeeTableRecords($prospects)
        ->assertCountTableRecords($prospects->count())
        ->assertTableBulkActionExists('bulk_update');

    $source = ProspectSource::factory()->create();

    $status = ProspectStatus::factory()->create();

    $description = 'abc123';
    $hsgrad = '2000';

    $component
        ->callTableBulkAction('bulk_update', $prospects, [
            'field' => 'description',
            'description' => $description,
        ])
        ->assertHasNoTableBulkActionErrors()
        ->callTableBulkAction('bulk_update', $prospects, [
            'field' => 'hsgrad',
            'hsgrad' => $hsgrad,
        ])
        ->assertHasNoTableBulkActionErrors()
        ->callTableBulkAction('bulk_update', $prospects, [
            'field' => 'source_id',
            'source_id' => $source->id,
        ])
        ->assertHasNoTableBulkActionErrors()
        ->callTableBulkAction('bulk_update', $prospects, [
            'field' => 'status_id',
            'status_id' => $status->id,
        ])
        ->assertHasNoTableBulkActionErrors();

    expect($prospects)
        ->each(
            fn ($prospect) => $prospect
                ->refresh()
                ->description->toBe($description)
                ->hsgrad->toBe($hsgrad)
                ->source_id->toBe($source->id)
                ->status_id->toBe($status->id)
        );
});

it('can filter prospects by `subscribed` prospects', function (): void {
    $user = User::factory()->licensed(LicenseType::cases())->create();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('subscription.view-any');
    $user->givePermissionTo('subscription.*.view');

    actingAs($user);

    $subscribedProspects = Prospect::factory()
        ->count(3)
        ->has(
            Subscription::factory()->state(['user_id' => $user->getKey()]),
            'subscriptions'
        )
        ->create();

    $notSubscribedProspects = Prospect::factory()->count(3)->create();

    Livewire::test(ListProspects::class)
        ->set('tableRecordsPerPage', 10)
        ->assertCanSeeTableRecords($notSubscribedProspects->merge($subscribedProspects))
        ->filterTable('subscribed')
        ->assertCanSeeTableRecords($subscribedProspects)
        ->assertCanNotSeeTableRecords($notSubscribedProspects);
});

it('can filter prospect by concerns', function (): void {
    asSuperAdmin();

    $activeStatusConcern = ConcernStatus::factory()
        ->state([
            'name' => 'Active',
            'classification' => SystemConcernStatusClassification::Active,
        ])
        ->create();

    $inprogressStatusConcern = ConcernStatus::factory()
        ->state([
            'name' => 'InProgress',
            'classification' => SystemConcernStatusClassification::Active,
        ])
        ->create();

    $prospectWithStatusActive = Prospect::factory()->create();

    $prospectWithStatusInprogress = Prospect::factory()->create();

    $activeConcerns = Concern::factory()
        ->count(3)
        ->for($prospectWithStatusActive, 'concern')
        ->state([
            'status_id' => $activeStatusConcern->getKey(),
        ])
        ->create();

    $inProgressConcerns = Concern::factory()
        ->count(2)
        ->for($prospectWithStatusInprogress, 'concern')
        ->state([
            'status_id' => $inprogressStatusConcern->getKey(),
        ])
        ->create();

    $prospectsWithoutConcerns = Prospect::factory()->count(5)->create();

    Livewire::test(ListProspects::class)
        ->set('tableRecordsPerPage', 10)
        ->assertCanSeeTableRecords($prospectsWithoutConcerns->merge([$prospectWithStatusActive, $prospectWithStatusInprogress]))
        ->filterTable('concerns', [$activeStatusConcern, $inprogressStatusConcern])
        ->assertCanSeeTableRecords([$prospectWithStatusActive, $prospectWithStatusInprogress])
        ->assertCanNotSeeTableRecords($prospectsWithoutConcerns)
        ->resetTableFilters()
        ->filterTable('concerns', [$activeStatusConcern])
        ->assertCanSeeTableRecords([$prospectWithStatusActive])
        ->assertCanNotSeeTableRecords($prospectsWithoutConcerns->merge([$prospectWithStatusInprogress]))
        ->removeTableFilter('concerns')
        ->assertCanSeeTableRecords($prospectsWithoutConcerns->merge([$prospectWithStatusActive, $prospectWithStatusInprogress]));
});

it('can filter prospects by conversion status via my population groups', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    $user->givePermissionTo('prospect.view-any');

    actingAs($user);

    $convertedProspects = Prospect::factory()
        ->count(3)
        ->for(Student::factory(), 'student')
        ->create();

    $notConvertedProspects = Prospect::factory()->count(3)->create();

    $convertedGroup = Group::factory()->create([
        'model' => GroupModel::Prospect,
        'user_id' => $user->getKey(),
        'filters' => [
            'queryBuilder' => [
                'rules' => [
                    'r1' => [
                        'type' => 'conversionStatus',
                        'data' => [
                            'operator' => 'conversionStatus',
                            'settings' => [],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $notConvertedGroup = Group::factory()->create([
        'model' => GroupModel::Prospect,
        'user_id' => $user->getKey(),
        'filters' => [
            'queryBuilder' => [
                'rules' => [
                    'r1' => [
                        'type' => 'conversionStatus',
                        'data' => [
                            'operator' => 'conversionStatus.inverse',
                            'settings' => [],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $convertedProspectIds = app(TranslateGroupFilters::class)
        ->execute($convertedGroup)
        ->pluck('prospects.id')
        ->values()
        ->all();

    $notConvertedProspectIds = app(TranslateGroupFilters::class)
        ->execute($notConvertedGroup)
        ->pluck('prospects.id')
        ->values()
        ->all();

    expect($convertedProspectIds)
        ->toEqualCanonicalizing($convertedProspects->pluck('id')->all())
        ->and($notConvertedProspectIds)
        ->toEqualCanonicalizing($notConvertedProspects->pluck('id')->all());
});

it('renders the bulk create concern action based on proper access', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.*.view');

    actingAs($user);

    Livewire::test(ListProspects::class)
        ->assertOk()
        ->assertTableBulkActionHidden('createConcern');

    $user->givePermissionTo('concern.create');
    $user->givePermissionTo('prospect.*.update');

    $user->refresh();

    Livewire::test(ListProspects::class)
        ->assertOk()
        ->assertTableBulkActionVisible('createConcern');
});

it('shows bulk assign tags action for authorized user', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.create');

    actingAs($user);

    $prospects = Prospect::factory()->count(5)->create();

    Livewire::test(ListProspects::class)
        ->assertCanSeeTableRecords($prospects)
        ->assertTableBulkActionHidden('bulkProspectTags');

    $user->givePermissionTo('prospect.*.update');

    Livewire::test(ListProspects::class)
        ->assertCanSeeTableRecords($prospects)
        ->assertTableBulkActionVisible('bulkProspectTags');
});

it('renders the bulk create interaction action based on proper access', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.*.view');

    actingAs($user);

    Livewire::test(ListProspects::class)
        ->assertOk()
        ->assertTableBulkActionHidden('createInteraction');

    $user->givePermissionTo('prospect.*.update');

    Livewire::test(ListProspects::class)
        ->assertOk()
        ->assertTableBulkActionVisible('createInteraction');
});

it('shows bulk subscription action for authorized user', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    $user->givePermissionTo('prospect.view-any');
    $user->givePermissionTo('prospect.create');

    actingAs($user);

    Livewire::test(ListProspects::class)
        ->assertOk()
        ->assertTableBulkActionHidden('bulkSubscription');

    $user->givePermissionTo('prospect.*.update');

    $prospects = Prospect::factory()->count(5)->create();

    Livewire::test(ListProspects::class)
        ->assertCanSeeTableRecords($prospects)
        ->assertTableBulkActionVisible('bulkSubscription')
        ->assertSuccessful();
});

test('the delete bulk action is gated by the delete permission', function (): void {
    $user = User::factory()->licensed(Prospect::getLicenseType())->create();

    $user->givePermissionTo('prospect.view-any');

    actingAs($user);

    Livewire::test(ListProspects::class)
        ->assertOk()
        ->assertTableBulkActionHidden(DeleteBulkAction::class);

    $user->givePermissionTo('prospect.*.delete');

    Livewire::test(ListProspects::class)
        ->assertOk()
        ->assertTableBulkActionVisible(DeleteBulkAction::class);
});

it('can filter prospects by organization', function (): void {
    asSuperAdmin();

    $organization = Organization::factory()->create();
    $prospectsInOrganization = Prospect::factory()->count(2)->for($organization)->create();
    $prospectInOtherOrganization = Prospect::factory()->for(Organization::factory())->create();
    $prospectWithoutOrganization = Prospect::factory()->create();

    Livewire::test(ListProspects::class)
        ->filterTable('organization_id', [$organization->getKey()])
        ->assertCanSeeTableRecords($prospectsInOrganization)
        ->assertCanNotSeeTableRecords([$prospectInOtherOrganization, $prospectWithoutOrganization]);
});

it('shows the organization under the name of a prospect', function (): void {
    asSuperAdmin();

    $prospectWithOrganization = Prospect::factory()->for(Organization::factory()->state(['name' => 'Acme Industries']))->create();
    $prospectWithoutOrganization = Prospect::factory()->create();

    Livewire::test(ListProspects::class)
        ->assertTableColumnHasDescription(Prospect::displayNameKey(), 'Acme Industries', $prospectWithOrganization)
        ->assertTableColumnHasDescription(Prospect::displayNameKey(), null, $prospectWithoutOrganization);
});

it('can search prospects by organization name', function (): void {
    asSuperAdmin();

    $matchingProspect = Prospect::factory()
        ->for(Organization::factory()->state(['name' => 'Acme Industries']))
        ->create(['first_name' => 'Jane', 'last_name' => 'Doe', 'full_name' => 'Jane Doe']);
    $matchingProspect->primaryEmailAddress->update(['address' => 'jane@example.test']);
    $matchingProspect->primaryPhoneNumber->updateQuietly(['number' => '+15555550100']);

    $otherProspect = Prospect::factory()
        ->for(Organization::factory()->state(['name' => 'Globex Corporation']))
        ->create(['first_name' => 'John', 'last_name' => 'Smith', 'full_name' => 'John Smith']);
    $otherProspect->primaryEmailAddress->update(['address' => 'john@example.test']);
    $otherProspect->primaryPhoneNumber->updateQuietly(['number' => '+15555550101']);

    Livewire::test(ListProspects::class)
        ->searchTable('Acme')
        ->assertCanSeeTableRecords([$matchingProspect])
        ->assertCanNotSeeTableRecords([$otherProspect]);
});

describe('when organization support is disabled', function (): void {
    beforeEach(function (): void {
        setOrganizationSupportEnabled(false);

        asSuperAdmin();
    });

    it('hides the organization filter', function (): void {
        Livewire::test(ListProspects::class)
            ->assertTableFilterHidden('organization_id');
    });

    it('does not show the organization under the name of a prospect', function (): void {
        $prospect = Prospect::factory()->for(Organization::factory())->create();

        Livewire::test(ListProspects::class)
            ->assertTableColumnHasDescription(Prospect::displayNameKey(), null, $prospect);
    });

    it('does not search prospects by organization name', function (): void {
        $prospect = Prospect::factory()
            ->for(Organization::factory()->state(['name' => 'Acme Industries']))
            ->create(['first_name' => 'Jane', 'last_name' => 'Doe', 'full_name' => 'Jane Doe']);
        $prospect->primaryEmailAddress->update(['address' => 'jane@example.test']);
        $prospect->primaryPhoneNumber->updateQuietly(['number' => '+15555550100']);

        Livewire::test(ListProspects::class)
            ->searchTable('Acme')
            ->assertCanNotSeeTableRecords([$prospect]);
    });
});

describe('prospect management', function (): void {
    it('forbids the list while Prospect Management is disabled even for a licensed user', function (): void {
        $user = User::factory()->licensed(Prospect::getLicenseType())->create();
        $user->givePermissionTo('prospect.view-any');

        Prospect::factory()->create();

        actingAs($user)
            ->get(ProspectResource::getUrl('index'))
            ->assertOk();

        setProspectManagementEnabled(false);

        expect($user->hasLicense(Prospect::getLicenseType()))->toBeFalse();

        actingAs($user)
            ->get(ProspectResource::getUrl('index'))
            ->assertForbidden();
    });
});

it('bulk updates the status to a converted status while student management is on', function (): void {
    asSuperAdmin();
    setStudentManagementEnabled(true);

    $converted = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::Converted]);
    $new = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::New]);

    $prospects = Prospect::factory()->count(2)->for($new, 'status')->create();

    Livewire::test(ListProspects::class)
        ->callTableBulkAction('bulk_update', $prospects, ['field' => 'status_id', 'status_id' => $converted->getKey()])
        ->assertHasNoTableBulkActionErrors();

    foreach ($prospects as $prospect) {
        expect($prospect->refresh()->status_id)->toBe($converted->getKey());
    }
});

it('does not bulk update the status to a converted status while student management is off', function (): void {
    asSuperAdmin();
    setStudentManagementEnabled(false);

    $converted = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::Converted]);
    $new = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::New]);

    $prospects = Prospect::factory()->count(2)->for($new, 'status')->create();

    Livewire::test(ListProspects::class)
        ->callTableBulkAction('bulk_update', $prospects, ['field' => 'status_id', 'status_id' => $converted->getKey()])
        ->assertHasTableBulkActionErrors(['status_id']);

    foreach ($prospects as $prospect) {
        expect($prospect->refresh()->status_id)->toBe($new->getKey());
    }

    Livewire::test(ListProspects::class)
        ->callTableBulkAction('bulk_update', $prospects, ['field' => 'status_id', 'status_id' => $new->getKey()])
        ->assertHasNoTableBulkActionErrors();
});

describe('status filters', function (): void {
    $statusFilterOptions = function (): array {
        $select = Livewire::test(ListProspects::class)
            ->instance()
            ->getTableFiltersForm()
            ->getFlatComponents()['status_id.values'];

        assert($select instanceof Select);

        return $select->getOptions();
    };

    it('offers a converted status in the list filter only while student management is on or a prospect uses it', function (bool $studentManagementEnabled, ?string $prospectState, bool $expectedOffered) use ($statusFilterOptions): void {
        asSuperAdmin();
        setStudentManagementEnabled($studentManagementEnabled);

        $converted = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::Converted]);
        $new = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::New]);

        if ($prospectState !== null) {
            $prospect = Prospect::factory()->for($converted, 'status')->create();

            if ($prospectState === 'trashed') {
                $prospect->delete();
            }
        }

        $options = $statusFilterOptions();

        expect($options)->toHaveKey($new->getKey())
            ->and(array_key_exists($converted->getKey(), $options))->toBe($expectedOffered);
    })->with([
        'on, unused' => [true, null, true],
        'off, unused' => [false, null, false],
        'off, in use' => [false, 'active', true],
        'off, only a soft-deleted prospect' => [false, 'trashed', false],
    ]);

    it('filters by a converted status that is offered while student management is off', function (): void {
        asSuperAdmin();
        setStudentManagementEnabled(false);

        $converted = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::Converted]);
        $new = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::New]);

        $convertedProspect = Prospect::factory()->for($converted, 'status')->create();
        $otherProspect = Prospect::factory()->for($new, 'status')->create();

        Livewire::test(ListProspects::class)
            ->assertTableColumnStateSet('status.name', $converted->name, $convertedProspect)
            ->filterTable('status_id', [$converted->getKey()])
            ->assertCanSeeTableRecords([$convertedProspect])
            ->assertCanNotSeeTableRecords([$otherProspect]);
    });

    it('offers a converted status in the group status constraint only while a prospect uses it when student management is off', function (): void {
        asSuperAdmin();
        setStudentManagementEnabled(false);

        $converted = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::Converted]);
        $new = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::New]);

        $offeredStatusIds = function (): array {
            $constraint = collect(ProspectsTable::getQueryBuilderConstraints())
                ->first(fn (Constraint $constraint): bool => $constraint->getName() === 'status')
                ->model(Prospect::class);

            $operator = $constraint->getOperators()['isRelatedTo'];
            assert($operator instanceof IsRelatedToOperator);
            $operator->constraint($constraint);

            return $operator->getRelationshipQuery()->pluck('prospect_statuses.id')->all();
        };

        expect($offeredStatusIds())->toContain($new->getKey())->not->toContain($converted->getKey());

        Prospect::factory()->for($converted, 'status')->create();

        expect($offeredStatusIds())->toContain($new->getKey(), $converted->getKey());
    });

    it('still resolves a group filtering on a converted status while student management is off', function (): void {
        asSuperAdmin();
        setStudentManagementEnabled(false);
        $user = auth()->user();

        $converted = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::Converted]);
        $new = ProspectStatus::factory()->create(['classification' => SystemProspectClassification::New]);

        $convertedProspects = Prospect::factory()->count(2)->for($converted, 'status')->create();
        $otherProspects = Prospect::factory()->count(2)->for($new, 'status')->create();

        $idsFor = function (string $operator) use ($user, $converted): array {
            $group = Group::factory()->create([
                'model' => GroupModel::Prospect,
                'user_id' => $user->getKey(),
                'filters' => [
                    'queryBuilder' => [
                        'rules' => [
                            'r1' => [
                                'type' => 'status',
                                'data' => [
                                    'operator' => $operator,
                                    'settings' => ['value' => $converted->getKey()],
                                ],
                            ],
                        ],
                    ],
                ],
            ]);

            return app(TranslateGroupFilters::class)->execute($group)->pluck('prospects.id')->all();
        };

        expect($idsFor('isRelatedTo'))->toEqualCanonicalizing($convertedProspects->pluck('id')->all())
            ->and($idsFor('isRelatedTo.inverse'))->toEqualCanonicalizing($otherProspects->pluck('id')->all());
    });
});
