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

namespace AdvisingApp\Campaign\Models;

use AdvisingApp\Audit\Models\Concerns\Auditable as AuditableTrait;
use AdvisingApp\Campaign\Database\Factories\CampaignActionFactory;
use AdvisingApp\Campaign\Enums\CampaignActionType;
use AdvisingApp\Engagement\Models\Concerns\HasEmailAttachments;
use App\Models\Media;
use Filament\Forms\Components\RichEditor\FileAttachmentProviders\SpatieMediaLibraryFileAttachmentProvider;
use Filament\Forms\Components\RichEditor\Models\Concerns\InteractsWithRichContent;
use Filament\Forms\Components\RichEditor\Models\Contracts\HasRichContent;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @mixin IdeHelperCampaignAction
 */
class CampaignAction extends Model implements Auditable, HasMedia, HasRichContent
{
    /** @use HasFactory<CampaignActionFactory> */
    use HasFactory;

    use HasVersion4Uuids;
    use UsesTenantConnection;
    use AuditableTrait;
    use HasEmailAttachments;

    /** @use InteractsWithMedia<Media> */
    use InteractsWithMedia;

    use InteractsWithRichContent;
    use SoftDeletes;

    protected $fillable = [
        'campaign_id',
        'type',
        'data',
        'execute_at',
        'cancelled_at',
        'execution_dispatched_at',
        'execution_finished_at',
    ];

    protected $casts = [
        'type' => CampaignActionType::class,
        'data' => 'array',
        'execute_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'execution_dispatched_at' => 'datetime',
        'execution_finished_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * @return HasMany<CampaignActionEducatable, $this>
     */
    public function campaignActionEducatables(): HasMany
    {
        return $this->hasMany(CampaignActionEducatable::class);
    }

    public function scopeCampaignEnabled(Builder $query): void
    {
        $query->whereRelation('campaign', 'enabled', true);
    }

    public function hasBeenExecuted(): bool
    {
        return ! is_null($this->execution_finished_at);
    }

    public function registerMediaCollections(): void
    {
        $this->registerEmailAttachmentsMediaCollection();
    }

    public function setUpRichContent(): void
    {
        $mergeTags = [
            'recipient first name' => '{{ recipient first name }}',
            'recipient last name' => '{{ recipient last name }}',
            'recipient full name' => '{{ recipient full name }}',
            'recipient email' => '{{ recipient email }}',
            'recipient preferred name' => '{{ recipient preferred name }}',
        ];

        $this->registerRichContent('subject')
            ->mergeTags($mergeTags);

        $this->registerRichContent('body')
            ->fileAttachmentsDisk('s3-public')
            ->fileAttachmentProvider(SpatieMediaLibraryFileAttachmentProvider::make())
            ->fileAttachmentsVisibility('public')
            ->mergeTags($mergeTags);
    }
}
