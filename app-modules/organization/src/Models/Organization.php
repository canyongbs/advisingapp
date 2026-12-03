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

namespace AdvisingApp\Organization\Models;

use AdvisingApp\Organization\Database\Factories\OrganizationFactory;
use AdvisingApp\Organization\Jobs\MatchUnaffiliatedProspects;
use AdvisingApp\Organization\Observers\OrganizationObserver;
use AdvisingApp\Prospect\Models\Prospect;
use App\Models\Media;
use CanyonGBS\Common\Models\Concerns\CanBeArchived;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Bus\PendingDispatch;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @mixin IdeHelperOrganization
 */
#[ObservedBy([OrganizationObserver::class])]
class Organization extends Model implements HasMedia
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    use HasUuids;
    use UsesTenantConnection;
    use CanBeArchived;
    use SoftDeletes;

    /** @use InteractsWithMedia<Media> */
    use InteractsWithMedia;

    /**
     * A hostname whose labels do not start or end with a hyphen.
     */
    public const string DOMAIN_PATTERN = '/^(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?\.)+[a-zA-Z]{2,63}$/';

    protected $fillable = [
        'name',
        'email',
        'phone_number',
        'website',
        'industry_id',
        'type_id',
        'description',
        'number_of_employees',
        'address',
        'city',
        'state',
        'postalcode',
        'country',
        'linkedin_url',
        'facebook_url',
        'twitter_url',
        'domains',
    ];

    protected $casts = [
        'domains' => 'array',
    ];

    public function registerMediaCollections(): void
    {
        $this
            ->addMediaCollection('organization_logo')
            ->singleFile()
            ->acceptsMimeTypes([
                'image/png',
                'image/jpeg',
                'image/gif',
                'image/webp',
                'image/jpg',
            ]);
    }

    /**
     * @return HasMany<Prospect, $this>
     */
    public function prospects(): HasMany
    {
        return $this->hasMany(Prospect::class);
    }

    /**
     * @return BelongsTo<OrganizationIndustry, $this>
     */
    public function industry(): BelongsTo
    {
        return $this->belongsTo(OrganizationIndustry::class);
    }

    /**
     * @return BelongsTo<OrganizationType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(OrganizationType::class);
    }

    protected static function booted(): void
    {
        static::unarchived(fn (Organization $organization): PendingDispatch => dispatch((new MatchUnaffiliatedProspects($organization))->afterCommit()));
    }
}
