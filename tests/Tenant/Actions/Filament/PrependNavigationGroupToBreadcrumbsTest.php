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

use AdvisingApp\Authorization\Filament\Pages\Reporting;
use AdvisingApp\Form\Filament\Resources\Forms\Resources\Workflows\Pages\EditWorkflow as FormNestedEditWorkflow;
use AdvisingApp\Form\Models\Form;
use AdvisingApp\ResourceHub\Filament\Resources\ResourceHubCategories\Pages\EditResourceHubCategory;
use AdvisingApp\ResourceHub\Models\ResourceHubCategory;
use AdvisingApp\StudentDataModel\Filament\Resources\Students\Pages\ViewStudent;
use AdvisingApp\StudentDataModel\Filament\Resources\Terms\Pages\ManageTerms;
use AdvisingApp\StudentDataModel\Models\Student;
use AdvisingApp\Workflow\Models\Workflow;
use AdvisingApp\Workflow\Models\WorkflowTrigger;
use App\Actions\Filament\PrependNavigationGroupToBreadcrumbs;
use App\Filament\Pages\ManageBrowserNotifications;
use Livewire\Livewire;

use function Tests\asSuperAdmin;

it('prepends the navigation group of the resource as an unlinked breadcrumb', function (): void {
    asSuperAdmin();

    $student = Student::factory()->create();

    $page = Livewire::test(ViewStudent::class, ['record' => $student->getKey()])->instance();
    $breadcrumbs = $page->getBreadcrumbs();

    expect(app(PrependNavigationGroupToBreadcrumbs::class)($page, $breadcrumbs))->toBe(['CRM', ...$breadcrumbs]);
});

it('prepends the navigation group of the cluster for a resource in a cluster', function (): void {
    asSuperAdmin();

    $page = Livewire::test(ManageTerms::class)->instance();
    $breadcrumbs = $page->getBreadcrumbs();

    expect(app(PrependNavigationGroupToBreadcrumbs::class)($page, $breadcrumbs))->toBe(['Settings', ...$breadcrumbs]);
});

it('prepends the navigation group of a page that is not part of a resource', function (): void {
    asSuperAdmin();

    $page = Livewire::test(Reporting::class)->instance();
    $breadcrumbs = $page->getBreadcrumbs();

    expect(app(PrependNavigationGroupToBreadcrumbs::class)($page, $breadcrumbs))->toBe(['User Management', ...$breadcrumbs]);
});

it('prepends the navigation group of a resource that is not registered in the navigation', function (): void {
    asSuperAdmin();

    $category = ResourceHubCategory::factory()->create();

    $page = Livewire::test(EditResourceHubCategory::class, ['record' => $category->getRouteKey()])->instance();
    $breadcrumbs = $page->getBreadcrumbs();

    expect(app(PrependNavigationGroupToBreadcrumbs::class)($page, $breadcrumbs))->toBe(['Settings', ...$breadcrumbs]);
});

it('prepends the navigation group of the parent resource for a nested resource', function (): void {
    asSuperAdmin();

    $form = Form::factory()->create();
    $workflow = Workflow::factory()
        ->for(
            WorkflowTrigger::factory()
                ->state([
                    'related_type' => $form->getMorphClass(),
                    'related_id' => $form->getKey(),
                ])
        )
        ->create();

    $page = Livewire::test(FormNestedEditWorkflow::class, [
        'parentRecord' => $form,
        'record' => $workflow->getRouteKey(),
    ])->instance();
    $breadcrumbs = $page->getBreadcrumbs();

    expect(app(PrependNavigationGroupToBreadcrumbs::class)($page, $breadcrumbs))->toBe(['CRM', ...$breadcrumbs]);
});

it('does not add a breadcrumb when there are no breadcrumbs', function (): void {
    asSuperAdmin();

    $student = Student::factory()->create();

    $page = Livewire::test(ViewStudent::class, ['record' => $student->getKey()])->instance();

    expect(app(PrependNavigationGroupToBreadcrumbs::class)($page, []))->toBe([]);
});

it('does not add a breadcrumb when the page has no navigation group', function (): void {
    asSuperAdmin();

    $page = Livewire::test(ManageBrowserNotifications::class)->instance();
    $breadcrumbs = $page->getBreadcrumbs();

    expect($breadcrumbs)->not->toBeEmpty()
        ->and(app(PrependNavigationGroupToBreadcrumbs::class)($page, $breadcrumbs))->toBe($breadcrumbs);
});
