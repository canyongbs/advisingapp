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

namespace AdvisingApp\Campaign\Models;

use AdvisingApp\Audit\Models\Concerns\Auditable as AuditableTrait;
use AdvisingApp\Campaign\Database\Factories\CampaignFactory;
use AdvisingApp\Campaign\Observers\CampaignObserver;
use AdvisingApp\Group\Models\Group;
use CanyonGBS\Common\Models\Concerns\CanBeArchived;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @mixin IdeHelperCampaign
 */
#[ObservedBy([CampaignObserver::class])]
class Campaign extends Model implements Auditable
{
    /** @use HasFactory<CampaignFactory> */
    use HasFactory;

    use HasVersion4Uuids;
    use UsesTenantConnection;
    use AuditableTrait;
    use SoftDeletes;
    use CanBeArchived {
        archive as protected archiveWithoutTransaction;
    }

    protected $fillable = [
        'name',
        'enabled',
        'segment_id',
    ];

    protected $casts = [
        'enabled' => 'boolean',
    ];

    /**
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'segment_id');
    }

    /**
     * @return HasMany<CampaignAction, $this>
     */
    public function actions(): HasMany
    {
        return $this->hasMany(CampaignAction::class);
    }

    /**
     * @param Builder<Campaign> $query
     */
    public function scopeHasNotBeenExecuted(Builder $query): void
    {
        $query->whereDoesntHave('actions', function (Builder $query): void {
            $query->whereNotNull('execution_finished_at');
        });
    }

    public function hasBeenExecuted(): bool
    {
        return $this->actions->contains(fn (CampaignAction $action): bool => $action->hasBeenExecuted());
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function archive(): bool
    {
        // The archiving event disables the campaign in a separate write from the archive
        // itself, so wrap both in a transaction to keep them atomic: a failure must not
        // leave a campaign disabled but not archived.
        return DB::transaction(fn (): bool => $this->archiveWithoutTransaction());
    }

    protected static function booted(): void
    {
        static::addGlobalScope('licensed', function (Builder $builder): void {
            if (! auth()->guard('web')->check()) {
                return;
            }

            $builder->whereHas('group');
        });

        static::archiving(function (Campaign $campaign): void {
            if ($campaign->enabled) {
                $campaign->enabled = false;
                $campaign->save();
            }
        });
    }
}
