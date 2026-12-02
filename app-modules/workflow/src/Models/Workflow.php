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

namespace AdvisingApp\Workflow\Models;

use AdvisingApp\Application\Models\Application;
use AdvisingApp\Audit\Models\Concerns\Auditable as AuditableTrait;
use AdvisingApp\Form\Models\Form;
use AdvisingApp\Workflow\Database\Factories\WorkflowFactory;
use AdvisingApp\Workflow\Observers\WorkflowObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids as HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Str;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @mixin IdeHelperWorkflow
 */
#[ObservedBy(WorkflowObserver::class)]
class Workflow extends Model implements Auditable
{
    use UsesTenantConnection;
    use SoftDeletes;
    use AuditableTrait;
    use HasUuids;

    /** @use HasFactory<WorkflowFactory> */
    use HasFactory;

    protected $fillable = [
        'workflow_trigger_id',
        'name',
        'is_enabled',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
    ];

    public static function generateUniqueName(string $baseName, Model $related): string
    {
        $name = $baseName;
        $counter = 2;

        while (
            static::query()
                ->where('related_type', $related->getMorphClass())
                ->where('related_id', $related->getKey())
                ->where('name', Str::lower($name))
                ->exists()
        ) {
            $name = "{$baseName}-{$counter}";
            $counter++;
        }

        return $name;
    }

    /**
     * @return BelongsTo<WorkflowTrigger, $this>
     */
    public function workflowTrigger(): BelongsTo
    {
        return $this->belongsTo(WorkflowTrigger::class);
    }

    /**
     * @return HasMany<WorkflowStep, $this>
     */
    public function workflowSteps(): HasMany
    {
        return $this->hasMany(WorkflowStep::class);
    }

    /**
     * The application whose trigger owns this workflow. Filament's nested workflow resource uses it as the inverse of `Application::workflows()`.
     *
     * @return BelongsToMany<Application, Workflow>
     */
    public function application(): BelongsToMany
    {
        return $this->belongsToTriggerRelated(Application::class, __FUNCTION__);
    }

    /**
     * The form whose trigger owns this workflow. Filament's nested workflow resource uses it as the inverse of `Form::workflows()`.
     *
     * @return BelongsToMany<Form, Workflow>
     */
    public function form(): BelongsToMany
    {
        return $this->belongsToTriggerRelated(Form::class, __FUNCTION__);
    }

    /**
     * The record of the given type that this workflow's trigger is related to.
     *
     * @template TRelatedModel of Model
     *
     * @param class-string<TRelatedModel> $related
     *
     * @return BelongsToMany<TRelatedModel, Workflow>
     */
    private function belongsToTriggerRelated(string $related, string $relationName): BelongsToMany
    {
        $instance = $this->newRelatedInstance($related);

        $relationship = new /** @extends BelongsToMany<TRelatedModel, Workflow> */ class ($instance->newQuery(), $this, 'workflow_triggers', 'id', 'related_id', 'workflow_trigger_id', $instance->getKeyName(), $relationName) extends BelongsToMany {
            /**
             * `workflow_triggers.related_id` is a string column, so compare the related record's UUID key as text.
             *
             * @param Builder<Model>|null $query
             */
            protected function performJoin($query = null): static
            {
                $query = $query ?: $this->query;

                $relatedKey = $query->getQuery()->getGrammar()->wrap($this->getQualifiedRelatedKeyName());

                $query->join(
                    $this->table,
                    fn (JoinClause $join) => $join->on(new Expression("{$relatedKey}::text"), '=', $this->getQualifiedRelatedPivotKeyName()),
                );

                return $this;
            }
        };

        return $relationship->wherePivot('related_type', $instance->getMorphClass());
    }
}
