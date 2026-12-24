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

namespace AdvisingApp\Engagement\Models;

use AdvisingApp\Engagement\Database\Factories\EmailTemplateFactory;
use AdvisingApp\Engagement\Models\Concerns\HasEmailAttachments;
use AdvisingApp\Engagement\Observers\EmailTemplateObserver;
use App\Models\Media;
use App\Models\User;
use Filament\Forms\Components\RichEditor\FileAttachmentProviders\SpatieMediaLibraryFileAttachmentProvider;
use Filament\Forms\Components\RichEditor\Models\Concerns\InteractsWithRichContent;
use Filament\Forms\Components\RichEditor\Models\Contracts\HasRichContent;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @mixin IdeHelperEmailTemplate
 */
#[ObservedBy([EmailTemplateObserver::class])]
class EmailTemplate extends Model implements HasMedia, HasRichContent
{
    /** @use HasFactory<EmailTemplateFactory> */
    use HasFactory;

    use HasVersion4Uuids;
    use UsesTenantConnection;
    use HasEmailAttachments;

    /** @use InteractsWithMedia<Media> */
    use InteractsWithMedia;

    use InteractsWithRichContent;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'description',
        'subject',
        'content',
    ];

    protected $casts = [
        'subject' => 'array',
        'content' => 'array',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function registerMediaCollections(): void
    {
        $this->registerEmailAttachmentsMediaCollection();
    }

    public function setUpRichContent(): void
    {
        $this->registerRichContent('subject')
            ->mergeTags([
                'recipient first name' => '{{ recipient first name }}',
                'recipient last name' => '{{ recipient last name }}',
                'recipient full name' => '{{ recipient full name }}',
                'recipient email' => '{{ recipient email }}',
                'recipient preferred name' => '{{ recipient preferred name }}',
                'user first name' => '{{ user first name }}',
                'user full name' => '{{ user full name }}',
                'user job title' => '{{ user job title }}',
                'user email' => '{{ user email }}',
                'user phone number' => '{{ user phone number }}',
            ]);

        $this->registerRichContent('content')
            ->fileAttachmentsDisk('s3-public')
            ->fileAttachmentProvider(SpatieMediaLibraryFileAttachmentProvider::make())
            ->fileAttachmentsVisibility('public')
            ->mergeTags([
                'recipient first name' => '{{ recipient first name }}',
                'recipient last name' => '{{ recipient last name }}',
                'recipient full name' => '{{ recipient full name }}',
                'recipient email' => '{{ recipient email }}',
                'recipient preferred name' => '{{ recipient preferred name }}',
                'user first name' => '{{ user first name }}',
                'user full name' => '{{ user full name }}',
                'user job title' => '{{ user job title }}',
                'user email' => '{{ user email }}',
                'user phone number' => '{{ user phone number }}',
            ]);
    }
}
