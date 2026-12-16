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

namespace AdvisingApp\Ai\Models;

use AdvisingApp\Ai\Database\Factories\AiAssistantFactory;
use AdvisingApp\Ai\Enums\AiModel;
use AdvisingApp\Ai\Enums\EmployeeAdvisorResourceHubArticleAccess;
use AdvisingApp\Ai\Exceptions\DefaultAssistantLockedPropertyException;
use AdvisingApp\Ai\Models\Concerns\CanAddAssistantLicenseGlobalScope;
use AdvisingApp\Ai\Models\Contracts\AiFile;
use AdvisingApp\Ai\Models\Scopes\AiAssistantConfidentialScope;
use AdvisingApp\Ai\Observers\AiAssistantObserver;
use AdvisingApp\Authorization\Models\UserGroup;
use AdvisingApp\ResourceHub\Models\ResourceHubArticle;
use AdvisingApp\ResourceHub\Models\ResourceHubCategory;
use AdvisingApp\Team\Models\Department;
use App\Models\Media;
use App\Models\User;
use CanyonGBS\Common\Models\Concerns\Auditable as AuditableTrait;
use CanyonGBS\Common\Models\Concerns\HasUserSaveTracking;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Config;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\File;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @mixin IdeHelperAiAssistant
 */
#[ObservedBy([AiAssistantObserver::class])] #[ScopedBy(AiAssistantConfidentialScope::class)]
class AiAssistant extends Model implements HasMedia, Auditable
{
    /** @use HasFactory<AiAssistantFactory> */
    use HasFactory;

    use HasVersion4Uuids;
    use UsesTenantConnection;
    use CanAddAssistantLicenseGlobalScope;
    use HasUserSaveTracking;

    /** @use InteractsWithMedia<Media> */
    use InteractsWithMedia;

    use SoftDeletes;
    use AuditableTrait;

    protected $fillable = [
        'archived_at',
        'assistant_id',
        'name',
        'model',
        'is_default',
        'description',
        'instructions',
        'knowledge',
        'is_confidential',
        'has_resource_hub_knowledge',
        'created_by_id',
        'last_updated_by_id',
        'resource_hub_article_access',
        'is_embed_enabled',
        'authorized_domains',
    ];

    protected $casts = [
        'archived_at' => 'datetime',
        'is_default' => 'bool',
        'model' => AiModel::class,
        'is_confidential' => 'bool',
        'has_resource_hub_knowledge' => 'bool',
        'resource_hub_article_access' => EmployeeAdvisorResourceHubArticleAccess::class,
        'is_embed_enabled' => 'bool',
        'authorized_domains' => 'json',
    ];

    protected ?bool $isUpvoted = null;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('avatar')
            ->acceptsFile(function (File $file): bool {
                if ($this->is_default) {
                    throw new DefaultAssistantLockedPropertyException('avatar');
                }

                return in_array($file->mimeType, [
                    'image/png',
                    'image/jpeg',
                    'image/gif',
                ]);
            });
    }

    public function registerMediaConversions(?SpatieMedia $media = null): void
    {
        $this->addMediaConversion('avatar-height-250px')
            ->performOnCollections('avatar')
            ->height(250);

        $this->addMediaConversion('thumbnail')
            ->performOnCollections('avatar')
            ->width(32)
            ->height(32);
    }

    /**
     * @return HasMany<AiThread, $this>
     */
    public function threads(): HasMany
    {
        return $this->hasMany(AiThread::class, 'assistant_id');
    }

    /**
     * @return HasMany<AiAssistantFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(AiAssistantFile::class, 'assistant_id');
    }

    /**
     * @return HasMany<AiAssistantUpvote, $this>
     */
    public function upvotes(): HasMany
    {
        return $this->hasMany(AiAssistantUpvote::class, 'assistant_id');
    }

    public function isUpvoted(): bool
    {
        return $this->isUpvoted ??= $this->upvotes()->whereBelongsTo(auth()->user())->exists();
    }

    public function upvote(): void
    {
        $this->upvotes()->create(['user_id' => auth()->id()]);

        $this->isUpvoted = true;
    }

    public function cancelUpvote(): void
    {
        $this->upvotes()->whereBelongsTo(auth()->user())->delete();

        $this->isUpvoted = false;
    }

    public function toggleUpvote(): void
    {
        if ($this->isUpvoted()) {
            $this->cancelUpvote();

            return;
        }

        $this->upvote();
    }

    public function isDefault(): bool
    {
        return $this->is_default ?? false;
    }

    public function canBeEmbedded(): bool
    {
        return $this->is_embed_enabled
            && (! $this->isDefault())
            && blank($this->archived_at);
    }

    /**
     * Whether a page at the given URL may embed this advisor. Only `https` pages on the app's own
     * host or an authorized domain qualify, so that tokens are never sent to a page that could
     * be read or altered in transit.
     */
    public function isAuthorizedEmbedOrigin(string $url): bool
    {
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            return false;
        }

        return in_array(parse_url($url, PHP_URL_HOST), [
            parse_url(Config::string('app.url'), PHP_URL_HOST),
            ...($this->authorized_domains ?? []),
        ], strict: true);
    }

    /**
     * @return BelongsToMany<User, $this, covariant AiAssistantConfidentialUser>
     */
    public function confidentialAccessUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ai_assistant_confidential_users')
            ->using(AiAssistantConfidentialUser::class)
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<Department, $this, covariant AiAssistantConfidentialDepartment>
     */
    public function confidentialAccessDepartments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class, 'ai_assistant_confidential_teams', 'ai_assistant_id', 'team_id')
            ->using(AiAssistantConfidentialDepartment::class)
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<UserGroup, $this, covariant AiAssistantConfidentialUserGroup>
     */
    public function confidentialAccessUserGroups(): BelongsToMany
    {
        return $this->belongsToMany(UserGroup::class, 'ai_assistant_confidential_user_groups')
            ->using(AiAssistantConfidentialUserGroup::class)
            ->withTimestamps();
    }

    /**
     * @return HasMany<AiAssistantUse, $this>
     */
    public function uses(): HasMany
    {
        return $this->hasMany(AiAssistantUse::class, 'assistant_id');
    }

    /**
     * @return HasMany<AiAssistantLink, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(AiAssistantLink::class, 'ai_assistant_id');
    }

    /**
     * @return array<AiFile>
     */
    public function getResourceHubArticles(): array
    {
        if (! $this->has_resource_hub_knowledge) {
            return [];
        }

        $categoryIds = $this->resourceHubCategories()->pluck('resource_hub_categories.id');

        return ResourceHubArticle::query()
            ->when(
                $this->resource_hub_article_access === EmployeeAdvisorResourceHubArticleAccess::Public,
                fn ($query) => $query->where('public', true)
            )
            ->when(
                $this->resource_hub_article_access === EmployeeAdvisorResourceHubArticleAccess::Internal,
                fn ($query) => $query->where('public', false)
            )
            ->when($categoryIds->isNotEmpty(), fn ($query) => $query->whereIn('category_id', $categoryIds))
            ->whereNotNull('article_details')
            ->get(['id', 'updated_at'])
            ->all();
    }

    /**
     * @return HasMany<EmployeeAdvisorCategory, $this>
     */
    public function categories(): HasMany
    {
        return $this->hasMany(EmployeeAdvisorCategory::class, 'employee_advisor_id');
    }

    /**
     * @return HasManyThrough<EmployeeAdvisorQuestion, EmployeeAdvisorCategory, $this>
     */
    public function questions(): HasManyThrough
    {
        return $this->hasManyThrough(
            EmployeeAdvisorQuestion::class,
            EmployeeAdvisorCategory::class,
            'employee_advisor_id',
            'category_id',
            'id',
            'id'
        );
    }

    /**
     * @return BelongsToMany<ResourceHubCategory, $this, covariant EmployeeAdvisorResourceHubCategory>
     */
    public function resourceHubCategories(): BelongsToMany
    {
        return $this->belongsToMany(ResourceHubCategory::class, 'employee_advisor_resource_hub_categories', 'employee_advisor_id')
            ->using(EmployeeAdvisorResourceHubCategory::class)
            ->withTimestamps();
    }
}
