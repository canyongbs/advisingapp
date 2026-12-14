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

namespace AdvisingApp\Engagement\Models\Concerns;

use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * @mixin InteractsWithMedia
 */
trait HasEmailAttachments
{
    public function registerEmailAttachmentsMediaCollection(): void
    {
        $this->addMediaCollection('attachments')
            ->useDisk('s3')
            ->acceptsMimeTypes([
                'video/3gpp',
                'video/3gpp2',
                'application/x-7z-compressed',
                'audio/aac',
                'video/x-msvideo',
                'image/bmp',
                'text/csv',
                'text/markdown',
                'application/msword',
                'application/vnd.ms-word',
                'application/vnd.ms-word.document.macroEnabled.12',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.ms-fontobject',
                'application/epub+zip',
                'image/gif',
                'application/gzip',
                'image/vnd.microsoft.icon',
                'text/calendar',
                'image/jpeg',
                'application/json',
                'audio/midi',
                'audio/mpeg',
                'video/mp4',
                'video/mpeg',
                'audio/ogg',
                'video/ogg',
                'video/quicktime',
                'application/ogg',
                'application/onenote',
                'audio/opus',
                'font/otf',
                'application/pdf',
                'image/png',
                'application/vnd.ms-powerpoint.slideshow.macroEnabled.12',
                'application/vnd.openxmlformats-officedocument.presentationml.slideshow',
                'application/vnd.ms-powerpoint',
                'application/vnd.ms-powerpoint.presentation.macroEnabled.12',
                'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                'application/vnd.ms-publisher',
                'application/x-rar-compressed',
                'application/vnd.ms-outlook',
                'application/rtf',
                'image/svg+xml',
                'application/x-tar',
                'image/tiff',
                'font/ttf',
                'text/plain',
                'application/vnd.visio',
                'audio/wav',
                'audio/webm',
                'video/webm',
                'image/webp',
                'audio/x-ms-wma',
                'video/x-ms-wmv',
                'font/woff',
                'font/woff2',
                'application/vnd.ms-excel',
                'application/vnd.ms-excel.sheet.binary.macroEnabled.12',
                'application/vnd.ms-excel.sheet.macroEnabled.12',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/xml',
                'text/xml',
                'application/zip',
            ]);
    }
}
