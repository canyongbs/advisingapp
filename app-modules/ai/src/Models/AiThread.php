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

namespace AdvisingApp\Ai\Models;

use AdvisingApp\Ai\Database\Factories\AiThreadFactory;
use AdvisingApp\Ai\Enums\AiThreadLockedReason;
use AdvisingApp\Ai\Events\AiThreadTrashed;
use AdvisingApp\Ai\Models\Concerns\CanAddAssistantLicenseGlobalScope;
use AdvisingApp\Ai\Models\Scopes\AiThreadScope;
use App\Models\Media;
use App\Models\User;
use App\Settings\DisplaySettings;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Livewire\Wireable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @mixin IdeHelperAiThread
 */
#[ScopedBy(AiThreadScope::class)]
class AiThread extends Model implements HasMedia, Wireable
{
    /** @use HasFactory<AiThreadFactory> */
    use HasFactory;

    use HasVersion4Uuids;
    use UsesTenantConnection;
    use CanAddAssistantLicenseGlobalScope;
    use SoftDeletes;
    use Prunable;

    /** @use InteractsWithMedia<Media> */
    use InteractsWithMedia;

    protected $fillable = [
        'thread_id',
        'name',
        'assistant_id',
        'folder_id',
        'user_id',
        'locked_at',
        'locked_reason',
        'is_preview',
        'named_by_user_at',
    ];

    protected $casts = [
        'locked_at' => 'datetime',
        'locked_reason' => AiThreadLockedReason::class,
        'saved_at' => 'datetime',
        'is_preview' => 'boolean',
        'named_by_user_at' => 'datetime',
    ];

    protected $dispatchesEvents = [
        'trashed' => AiThreadTrashed::class,
    ];

    /**
     * @return BelongsTo<AiAssistant, $this>
     */
    public function assistant(): BelongsTo
    {
        return $this->belongsTo(AiAssistant::class, 'assistant_id');
    }

    /**
     * @return BelongsTo<AiThreadFolder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(AiThreadFolder::class, 'folder_id');
    }

    /**
     * @phpstan-impure
     *
     * @return HasMany<AiMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class, 'thread_id');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        /** @phpstan-ignore argument.templateType (We are using some Laravel magic here to use Tenant as a Pivot without actually being a pivot) */
        return $this->belongsToMany(
            User::class,
            table: 'ai_messages',
            foreignPivotKey: 'thread_id',
        )->using(AiMessage::class); // @phpstan-ignore argument.type (Same as above)
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()
            ->whereNotNull('deleted_at')
            ->where('deleted_at', '<=', now()->subDays(7))
            ->whereDoesntHave('messages', fn (Builder $query) => $query->withTrashed());
    }

    public function toLivewire()
    {
        return [
            'id' => $this->getKey(),
            'name' => $this->name,
        ];
    }

    public static function fromLivewire($value)
    {
        return AiThread::query()->find($value['id']);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('generated_images');
    }

    /**
     * @return Attribute<CarbonInterface|null, never>
     */
    protected function lastEngagedAt(): Attribute
    {
        return Attribute::make(
            get: function (): ?CarbonInterface {
                $timezone = app(DisplaySettings::class)->getTimezone();

                $date = array_key_exists('messages_max_created_at', $this->getAttributes())
                    ? $this->getAttributeValue('messages_max_created_at')
                    : $this->messages()
                        ->latest()
                        ->value('created_at');

                if (! $date) {
                    return null;
                }

                return Carbon::parse($date)->setTimezone($timezone);
            }
        );
    }
}
