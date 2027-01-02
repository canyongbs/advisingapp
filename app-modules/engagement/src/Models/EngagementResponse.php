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

namespace AdvisingApp\Engagement\Models;

use AdvisingApp\Audit\Models\Concerns\Auditable as AuditableTrait;
use AdvisingApp\Engagement\Database\Factories\EngagementResponseFactory;
use AdvisingApp\Engagement\Enums\EngagementResponseStatus;
use AdvisingApp\Engagement\Enums\EngagementResponseType;
use AdvisingApp\Engagement\Models\Contracts\HasDeliveryMethod;
use AdvisingApp\Engagement\Observers\EngagementResponseObserver;
use AdvisingApp\Notification\Enums\NotificationChannel;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\StudentDataModel\Models\Student;
use AdvisingApp\Timeline\Models\Contracts\ProvidesATimeline;
use AdvisingApp\Timeline\Models\Timeline;
use AdvisingApp\Timeline\Timelines\EngagementResponseTimeline;
use App\Models\Media;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use League\HTMLToMarkdown\HtmlConverter;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * @mixin IdeHelperEngagementResponse
 */
#[ObservedBy([EngagementResponseObserver::class])]
class EngagementResponse extends Model implements Auditable, ProvidesATimeline, HasDeliveryMethod, HasMedia
{
    /** @use HasFactory<EngagementResponseFactory> */
    use HasFactory;

    use HasVersion4Uuids;
    use UsesTenantConnection;
    use AuditableTrait;
    use SoftDeletes;

    /** @use InteractsWithMedia<Media> */
    use InteractsWithMedia;

    protected $fillable = [
        'sender_id',
        'sender_type',
        'content',
        'sent_at',
        'subject',
        'type',
        'raw',
        'status',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'type' => EngagementResponseType::class,
        'status' => EngagementResponseStatus::class,
    ];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('attachments');
        $this->addMediaCollection('inline_attachments');
    }

    /**
     * @return MorphOne<Timeline, $this>
     */
    public function timelineRecord(): MorphOne
    {
        return $this->morphOne(Timeline::class, 'timelineable');
    }

    public function timeline(): EngagementResponseTimeline
    {
        return new EngagementResponseTimeline($this);
    }

    /**
     * @return Collection<int, EngagementResponse>
     */
    public static function getTimelineData(Model $forModel): Collection
    {
        return $forModel->orderedEngagementResponses()->get();
    }

    public function getBodyMarkdown(): string
    {
        return stripslashes((new HtmlConverter())->convert($this->getBody()));
    }

    public function getBody(): HtmlString
    {
        $content = $this->content ?? '';

        if (preg_match('/<body[^>]*>(.*?)<\/body>/is', $content, $matches)) {
            $content = $matches[1];
        }

        foreach ($this->getMedia('inline_attachments') as $inlineAttachment) {
            $inlineAttachmentTemporaryUrl = $inlineAttachment->getTemporaryUrl(now()->addDay());

            $cid = $inlineAttachment->getCustomProperty('cid');

            if (is_string($cid)) {
                assert(is_string($content));

                $content = Str::replace(
                    "\"cid:{$cid}\"",
                    '"' . $inlineAttachmentTemporaryUrl . '"',
                    $content,
                );

                // In case single quotes are used in the HTML
                $content = Str::replace(
                    "'cid:{$cid}'",
                    '\'' . $inlineAttachmentTemporaryUrl . '\'',
                    $content,
                );
            }

            $content = preg_replace(
                '/src\s*=\s*["\']data:image[^\s>]+/i',
                'src="' . $inlineAttachmentTemporaryUrl . '"',
                $content,
                1
            );
        }

        return str(
            (new HtmlSanitizer(
                (new HtmlSanitizerConfig())
                    ->allowSafeElements()
                    ->forceHttpsUrls()
                    ->withMaxInputLength(500000)
            ))
                ->sanitize($content)
        )
            ->toHtmlString();
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function sender(): MorphTo
    {
        return $this->morphTo(
            name: 'sender',
            type: 'sender_type',
            id: 'sender_id',
        );
    }

    public function scopeSentByStudent(Builder $query): void
    {
        $query->where('sender_type', resolve(Student::class)->getMorphClass());
    }

    public function scopeSentByProspect(Builder $query): void
    {
        $query->where('sender_type', resolve(Prospect::class)->getMorphClass());
    }

    public function getDeliveryMethod(): NotificationChannel
    {
        return match ($this->type) {
            EngagementResponseType::Email => NotificationChannel::Email,
            EngagementResponseType::Sms => NotificationChannel::Sms,
        };
    }

    /**
    * @return HasMany<EngagementResponseActionedNote, $this>
    */
    public function actionedNotes(): HasMany
    {
        return $this->hasMany(EngagementResponseActionedNote::class);
    }

    /**
     * @return HasOne<EngagementResponseActionedNote, $this>
     */
    public function latestActionedNote(): HasOne
    {
        return $this->actionedNotes()->one()->latestOfMany();
    }
}
