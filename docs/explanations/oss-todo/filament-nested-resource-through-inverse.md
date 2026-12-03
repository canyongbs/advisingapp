# Upstream fix — `filament/filament`: nested resource pages throw when the inverse relationship is not a `BelongsTo` or `BelongsToMany`

PR Opened: _not yet_

## Target package

- **Package:** `filament/filament`
- **Versions observed:** `5.12.4` (Advising App) and `4.17.4` (Olympus); introduced in `5.12.1` / `4.17.1`
- **Repository:** https://github.com/filamentphp/filament
- **Affected code:** `Filament\Resources\ParentResourceRegistration::getInverseRelationship()`, and its callers `Filament\Resources\Pages\Page::resolveRecord()` and `Filament\Resources\Pages\Concerns\InteractsWithParentRecord`
- **Introduced by:** [#21094](https://github.com/filamentphp/filament/pull/21094) ("fix: preserve nested resource relationship constraints"), part of the `4.17.1` security release
- **Target branch:** `4.x` (bug fix), merged up to `5.x`

## Environment where reproduced

- Laravel `13.45.0`, PHP `8.4`, Filament `5.12.4`.
- A nested resource whose record has no relationship back to its parent.

## Summary

Before `5.12.1`, `Page::resolveRecord()` attached the already-resolved parent record to the child with `setRelation()`, using the inverse relationship's **name** only. Since #21094 it first calls `getInverseRelationship($record)` and only attaches the parent when that is a `BelongsTo`:

```php
if ($parentRecord && (static::getResource()::getParentResourceRegistration()->getInverseRelationship($record) instanceof BelongsTo)) {
    $record->setRelation(static::getResource()::getParentResourceRegistration()->getInverseRelationshipName(), $parentRecord);
}
```

`getInverseRelationship()` is declared to return `BelongsTo | BelongsToMany`, and calls the inverse relationship method on the child. When the child has no such method, or reaches its parent through another model (a `HasOneThrough`), this throws before the `instanceof` check runs. Every view and edit page of such a nested resource fails. `InteractsWithParentRecord` makes the same call for resources nested more than one level deep.

The parent scoping that #21094 adds (resolving the record through `scopeEloquentQueryToParent()`) does not use the inverse relationship and is unaffected.

## Symptom / error

```
Call to undefined method AdvisingApp\Workflow\Models\Workflow::application()
```

or, when the inverse is a through relationship (as in Olympus):

```
Filament\Resources\ParentResourceRegistration::getInverseRelationship(): Return value must be of type
Illuminate\Database\Eloquent\Relations\BelongsTo|Illuminate\Database\Eloquent\Relations\BelongsToMany,
Illuminate\Database\Eloquent\Relations\HasOneThrough returned
```

## Reproduction

1. An `Application` has many workflows through its workflow triggers (`Application::workflows()` is a `HasManyDeep`). A `Workflow` belongs to a `WorkflowTrigger`, which is morphed to the application through `related_type` and `related_id`. `Workflow` has no relationship back to the application.
2. Nest a workflow resource under `ApplicationResource` with `ApplicationResource::asParent()->relationship('workflows')`, overriding `scopeEloquentQueryToParent()` to scope workflows by their trigger.
3. Open a nested workflow's edit page: the error above.

## Proposed fix

Only the `instanceof BelongsTo` check needs the relationship, so it must not throw for other relationship types or when there is none:

1. Widen `ParentResourceRegistration::getInverseRelationship()` to return `?Relation`, returning `null` when the child model has no method with the inverse relationship's name. Callers already narrow it with `instanceof`.
2. Treat a singular through relationship like a `BelongsTo` when attaching the parent, since a `HasOneThrough` also points at exactly one parent record:

    ```php
    $inverseRelationship = $registration->getInverseRelationship($record);

    if ($parentRecord && (($inverseRelationship instanceof BelongsTo) || ($inverseRelationship instanceof HasOneThrough))) {
        $record->setRelation($registration->getInverseRelationshipName(), $parentRecord);
    }
    ```

Apply the same change in `InteractsWithParentRecord`.

## Suggested tests

- A nested resource whose child has no inverse relationship method: its view and edit pages load.
- A nested resource whose inverse relationship is a `HasOneThrough`: its view and edit pages load, and the record's inverse relationship is set to the parent record.
- The existing `BelongsTo` and `BelongsToMany` cases are unchanged (`BelongsToMany` keeps the real collection).
- A resource nested two levels deep through a `HasOneThrough`.

## Downstream workaround (current Advising App code)

`AdvisingApp\Workflow\Filament\Resources\Workflows\Pages\EditWorkflow::resolveRecord()` is a copy of Filament's method without the step that attaches the parent record. The application and form nested workflow pages both extend it. Record resolution is still scoped to the parent application or form through each nested `WorkflowResource::scopeEloquentQueryToParent()`. When the page is not nested, it behaves as Filament's original.

- **Tests:** `app-modules/application/tests/Tenant/Filament/Resources/Applications/RelationManagers/WorkflowsRelationManagerTest.php` and `app-modules/form/tests/Tenant/Filament/Resources/Forms/RelationManagers/WorkflowsRelationManagerTest.php` open the nested edit pages and fail without the workaround.
- **Keep in sync:** until this is removed, compare the override with `Filament\Resources\Pages\Page::resolveRecord()` on every Filament upgrade.

## Consuming-app cleanup (after this ships)

> **Implementing the upstream fix? Ignore this section.** It lists Advising App changes to make **after** the fix is released and we upgrade. They are not part of the Filament change.

1. Run `pls exec app composer update filament/filament` to get a release that contains the fix.
2. Delete the `resolveRecord()` override from `app-modules/workflow/src/Filament/Resources/Workflows/Pages/EditWorkflow.php`, and the `Builder` and `ModelNotFoundException` imports it added.
3. Run the nested workflow tests listed above.
4. Delete this document.

## Suggested PR title & description

**Title:** Don't throw for nested resources whose inverse relationship is not a `BelongsTo` or `BelongsToMany`

**Description:**

> Since #21094, `Page::resolveRecord()` calls `ParentResourceRegistration::getInverseRelationship()` to check whether the inverse relationship is a `BelongsTo` before attaching the parent record. That method is declared to return `BelongsTo | BelongsToMany` and calls the relationship method on the child, so a nested resource whose child reaches its parent through an intermediate model (`HasOneThrough`), or has no relationship back to it, now fails on every view and edit page. This widens the return type to `?Relation`, so the existing `instanceof` checks decide, and attaches the parent for a `HasOneThrough` as well, since it also points at a single parent record. The parent scoping added in #21094 is unchanged. Adds tests for a missing inverse relationship and a `HasOneThrough` inverse, including a resource nested two levels deep.
