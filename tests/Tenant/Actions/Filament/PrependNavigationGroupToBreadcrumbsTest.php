<?php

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
