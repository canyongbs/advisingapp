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

namespace AdvisingApp\Workflow\Filament\Resources\Workflows\Pages;

use AdvisingApp\Workflow\Filament\Resources\Workflows\WorkflowResource;
use AdvisingApp\Workflow\Models\Workflow;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class EditWorkflow extends EditRecord
{
    protected static string $resource = WorkflowResource::class;

    /**
     * Filament's `resolveRecord()`, except that it does not attach the parent record. Since Filament 5.12.1 it builds
     * the inverse relationship to check that it is a `BelongsTo`, and throws because workflows nested under an
     * application or a form have no relationship back to it.
     * Remove this override once that is fixed upstream: docs/explanations/oss-todo/filament-nested-resource-through-inverse.md
     */
    protected function resolveRecord(int | string $key): Model
    {
        $this->mountParentRecord();

        $parentRecord = $this->getParentRecord();

        return static::getResource()::resolveRecordRouteBinding(
            $key,
            fn (Builder $query): Builder => $parentRecord
                ? static::getResource()::scopeEloquentQueryToParent($query->useWritePdo(), $parentRecord)
                : $query->useWritePdo(),
        ) ?? throw (new ModelNotFoundException())->setModel(static::getResource()::getModel(), [$key]);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();

        assert($record instanceof Workflow);

        $data['workflowTrigger'] = [
            'sub_related_type' => $record->workflowTrigger->sub_related_type,
            'sub_related_id' => $record->workflowTrigger->sub_related_id,
            'event' => $record->workflowTrigger->event?->value,
        ];

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof Workflow);

        $triggerData = $data['workflowTrigger'] ?? [];
        unset($data['workflowTrigger']);

        $record->update($data);

        if (! empty($triggerData)) {
            $record->workflowTrigger->update($triggerData);
        }

        return $record;
    }
}
