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

namespace App\Models;

use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Observers\MediaObserver;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Mail\Attachment;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * @mixin IdeHelperMedia
 */
#[ObservedBy([MediaObserver::class])]
class Media extends SpatieMedia
{
    /**
     * @return MorphTo<Model, $this>
     */
    public function createdBy(): MorphTo
    {
        return $this->morphTo('createdBy');
    }

    /**
     * Build an RFC 6266 `attachment` Content-Disposition value safe to pass to S3.
     */
    public function attachmentContentDisposition(): string
    {
        return $this->makeContentDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $this->file_name);
    }

    /**
     * Stored file names are random, so email attachments are named after the uploaded name instead.
     */
    public function mailAttachment(string $conversion = ''): Attachment
    {
        return parent::mailAttachment($conversion)->as($this->getDownloadFilename());
    }

    /**
     * Stored file names are random, so downloads use the uploaded name with the stored extension instead.
     */
    public function getDownloadFilename(): string
    {
        if (trim($this->name) === '') {
            return $this->file_name;
        }

        if ($this->extension === '') {
            return $this->name;
        }

        return "{$this->name}.{$this->extension}";
    }

    /**
     * Name the downloaded file after {@see getDownloadFilename()} unless the caller already chose a filename.
     *
     * @param array<string, mixed> $options
     */
    public function getTemporaryUrl(?DateTimeInterface $expiration = null, string $conversionName = '', array $options = []): string
    {
        if ($conversionName === '') {
            $disposition = $options['ResponseContentDisposition'] ?? HeaderUtils::DISPOSITION_INLINE;

            $type = is_string($disposition) ? Str::lower(trim($disposition)) : null;

            if (in_array($type, [HeaderUtils::DISPOSITION_ATTACHMENT, HeaderUtils::DISPOSITION_INLINE], strict: true)) {
                $options['ResponseContentDisposition'] = $this->makeContentDisposition($type, $this->getDownloadFilename());
            }
        }

        return parent::getTemporaryUrl($expiration, $conversionName, $options);
    }

    public function getCreatedByNameAttribute(): string
    {
        if (! ($creator = $this->createdBy)) {
            return 'N/A';
        }

        return match (true) {
            $creator instanceof User => (string) $creator->name,
            $creator instanceof Student => trim("{$creator->first} {$creator->last}") ?: ((string) $creator->full_name ?: 'N/A'),
            $creator instanceof Prospect => trim("{$creator->first_name} {$creator->last_name}") ?: 'N/A',
            default => 'N/A',
        };
    }

    public function getCreatedBySubLabelAttribute(): ?string
    {
        if (! ($creator = $this->createdBy)) {
            return null;
        }

        return match (true) {
            $creator instanceof User => $this->getUserSubLabel($creator),
            $creator instanceof Student => 'Student',
            $creator instanceof Prospect => 'Prospect',
            default => null,
        };
    }

    /**
     * S3 rejects `response-content-disposition` values that are not representable in
     * ISO-8859-1 (e.g. a file name containing a narrow no-break space), so the real
     * UTF-8 name is carried in the RFC 5987 `filename*` parameter alongside an ASCII fallback.
     */
    private function makeContentDisposition(string $type, string $filename): string
    {
        $filename = str_replace(['/', '\\'], '', $filename);

        $fallback = Str::of($filename)
            ->ascii()
            ->replace(['%', '"'], '')
            ->trim()
            ->toString();

        return HeaderUtils::makeDisposition(
            $type,
            $filename !== '' ? $filename : 'download',
            $fallback !== '' ? $fallback : 'download',
        );
    }

    private function getUserSubLabel(User $creator): ?string
    {
        $jobTitle = (string) ($creator->job_title ?? '');
        $departmentName = (string) ($creator->department->name ?? '');

        if ($jobTitle && $departmentName) {
            return "{$jobTitle} ({$departmentName})";
        }

        return $jobTitle ?: ($departmentName ?: null);
    }
}
