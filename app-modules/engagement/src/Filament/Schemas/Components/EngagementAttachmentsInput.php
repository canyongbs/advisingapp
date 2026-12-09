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

namespace AdvisingApp\Engagement\Filament\Schemas\Components;

use AdvisingApp\Engagement\Models\EmailTemplate;
use AdvisingApp\Engagement\Models\EngagementSentAttachment;
use App\Features\EmailAttachmentsFeature;
use App\Models\Media;
use Closure;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Support\Components\Attributes\Exposed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Livewire\Attributes\Renderless;
use Livewire\Facades\GenerateSignedUploadUrlFacade;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use LogicException;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;
use Throwable;

class EngagementAttachmentsInput extends SpatieMediaLibraryFileUpload
{
    /**
     * Amazon SES rejects messages over 40 MB after base64 encoding, which grows attachments by about a third. Keeping
     * the attachments to 25 MB leaves room for the encoding, the body and the headers.
     */
    public const int MAX_TOTAL_SIZE_IN_KILOBYTES = 25 * 1024;

    public const string FILES_ADDED_EVENT = 'engagement-attachments-added';

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('File Attachments');
        $this->collection('attachments');
        $this->disk('s3');
        $this->visibility('private');
        $this->acceptedFileTypes(function (SpatieMediaLibraryFileUpload $component): ?array {
            $model = $component->getModel();

            if (blank($model)) {
                return null;
            }

            $record = new $model();

            throw_unless(
                $record instanceof HasMedia,
                new LogicException("The [{$model}] model must implement [" . HasMedia::class . '] to store email attachments.'),
            );

            return $record->getMediaCollection($component->getCollection())?->acceptsMimeTypes;
        });
        $this->maxSize(20 * 1024);
        $this->maxFiles(15);
        $this->multiple();
        $this->downloadable();
        $this->previewable(false);
        $this->visible(fn (): bool => EmailAttachmentsFeature::active());
        $this->columnSpanFull();

        // Filament's uploader does not reload its files while it holds an upload that has not been saved, so files
        // added on the server, such as a loaded template's, are reloaded when this event names the field. The reload
        // waits while a file is uploading, as Filament does, so the list is not replaced before that file is in the
        // state. `getFiles()`, `pond`, `shouldUpdateState` and `isProcessingFiles` belong to Filament's
        // `fileUploadFormComponent` Alpine component.
        $this->extraAlpineAttributes(function (EngagementAttachmentsInput $component): array {
            $statePath = Js::from($component->getStatePath());

            return [
                'x-on:' . static::FILES_ADDED_EVENT . '.window' => <<<JS
                    if (\$event.detail.statePath !== {$statePath}) { return }
                    const isUploading = () => (! shouldUpdateState) || isProcessingFiles
                    const reload = async () => {
                        if (! pond) { return }
                        if (isUploading()) { setTimeout(reload, 250); return }
                        const files = await getFiles()
                        if (! pond) { return }
                        if (isUploading()) { setTimeout(reload, 250); return }
                        pond.files = files
                    }
                    reload()
                    JS,
            ];
        });

        // Campaign and workflow steps save their relationships twice when they are created. Keying the saved files
        // by media UUID, as when existing media is loaded, stops the second save deleting them as abandoned.
        $this->saveRelationshipsUsing(static function (EngagementAttachmentsInput $component): void {
            $component->deleteAbandonedFiles();
            $component->copyEmailTemplateAttachments();
            $component->saveUploadedFiles();

            $uuids = array_filter(Arr::wrap($component->getRawState()), is_string(...));

            $component->rawState(array_combine($uuids, $uuids));
        });

        $this->getUploadedFileUsing(static function (EngagementAttachmentsInput $component, string $file): ?array {
            $media = $component->findAttachment($file);

            if (! $media) {
                return null;
            }

            try {
                $url = $media->getTemporaryUrl(now()->addMinutes(30)->endOfHour());
            } catch (Throwable) {
                $url = null;
            }

            return [
                'name' => $media->getDownloadFilename(),
                'size' => $media->size,
                'type' => $media->mime_type,
                'url' => $url,
            ];
        });
    }

    public static function getDefaultName(): ?string
    {
        return 'attachments';
    }

    /**
     * Filament leaves uploads that have not been saved out, so reloading the files would drop them from the list.
     *
     * @return array<array{name: string, size: int, type: string, url: string, openableUrl?: string, downloadableUrl?: string} | null> | null
     */
    #[Exposed]
    #[Renderless]
    public function getUploadedFiles(): ?array
    {
        $uploadedFiles = parent::getUploadedFiles() ?? [];

        foreach (Arr::wrap($this->getRawState()) as $key => $file) {
            if (! $file instanceof TemporaryUploadedFile) {
                continue;
            }

            $uploadedFiles[$key] = [
                'name' => $file->getClientOriginalName(),
                'size' => (int) $file->getSize(),
                'type' => (string) $file->getMimeType(),
                'url' => GenerateSignedUploadUrlFacade::signedRoute('livewire.preview-file', now()->addMinutes(30)->endOfHour(), ['filename' => $file->getFilename()]),
            ];
        }

        return $uploadedFiles;
    }

    /**
     * Campaign and workflow emails keep the step files they were sent with, so a removed file that an email has been
     * sent with is moved out of the collection instead of being deleted.
     *
     * Each file's row is locked first. An email recording the file holds a key share lock on that row until its
     * transaction commits, so the lock waits for it and the check then sees the email's record.
     */
    public function deleteAbandonedFiles(): void
    {
        if (! $this->isDeletable()) {
            return;
        }

        $uuids = array_map(Str::lower(...), array_keys(Arr::wrap($this->getRawState())));

        $this->getScopedMedia()
            ->reject(static fn (SpatieMedia $media): bool => in_array(Str::lower($media->uuid), $uuids, strict: true))
            ->each(static function (SpatieMedia $media): void {
                DB::transaction(static function () use ($media): void {
                    $lockedMedia = Media::query()->whereKey($media->getKey())->lockForUpdate()->first();

                    if (! $lockedMedia) {
                        return;
                    }

                    if (! EngagementSentAttachment::query()->whereBelongsTo($lockedMedia)->exists()) {
                        $lockedMedia->delete();

                        return;
                    }

                    $lockedMedia->collection_name = 'sent_attachments';
                    $lockedMedia->save();
                });
            });
    }

    /**
     * Adds an email template's attachments to the files, skipping any that are already there. They are copied to
     * the record when it is saved, so later changes to the template do not affect it.
     */
    public function addEmailTemplateAttachments(EmailTemplate $emailTemplate): void
    {
        $files = Arr::wrap($this->getRawState());

        foreach ($emailTemplate->getMedia('attachments') as $attachment) {
            if (in_array($attachment->uuid, $files, strict: true)) {
                continue;
            }

            $files[$attachment->uuid] = $attachment->uuid;
        }

        $this->rawState($files);

        $this->getLivewire()->dispatch(static::FILES_ADDED_EVENT, statePath: $this->getStatePath());
    }

    /**
     * A file the form already holds is either one of the record's own attachments or, once a template has been
     * loaded, one of an email template's attachments. Nothing else can be referenced, whatever UUID is submitted.
     */
    public function findAttachment(string $uuid): ?Media
    {
        $record = $this->getRecord();

        if (! Str::isUuid($uuid)) {
            return null;
        }

        return Media::query()
            ->where('uuid', $uuid)
            ->where('collection_name', $this->getCollection())
            ->where(fn (Builder $query) => $query
                ->where('model_type', (new EmailTemplate())->getMorphClass())
                ->when(
                    $record instanceof Model,
                    fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query
                        ->where('model_type', $record->getMorphClass())
                        ->where('model_id', $record->getKey())),
                ))
            ->first();
    }

    /**
     * The names of the files the form holds, including uploads that have not been saved yet, which
     * `getUploadedFiles()` does not describe.
     *
     * @return array<string>
     */
    public function getFileNames(): array
    {
        $uploadedFiles = $this->getUploadedFiles() ?? [];

        return collect(Arr::wrap($this->getRawState()))
            ->map(fn (mixed $file, int | string $key): ?string => ($file instanceof TemporaryUploadedFile)
                ? $file->getClientOriginalName()
                : ($uploadedFiles[$key]['name'] ?? null))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Filament applies custom rules to each file, so the combined size is checked against the whole list here.
     *
     * @return array<mixed>
     */
    public function getValidationRules(): array
    {
        return [
            ...parent::getValidationRules(),
            function (string $attribute, mixed $value, Closure $fail): void {
                $totalSize = collect(Arr::wrap($value))
                    ->sum(fn (mixed $file): int => match (true) {
                        $file instanceof TemporaryUploadedFile => (int) $file->getSize(),
                        is_string($file) => (int) $this->findAttachment($file)?->size,
                        default => 0,
                    });

                if ($totalSize <= (static::MAX_TOTAL_SIZE_IN_KILOBYTES * 1024)) {
                    return;
                }

                $fail('The file attachments must not be larger than ' . (static::MAX_TOTAL_SIZE_IN_KILOBYTES / 1024) . ' MB in total.');
            },
        ];
    }

    protected function copyEmailTemplateAttachments(): void
    {
        $record = $this->getRecord();

        if (! $record instanceof HasMedia) {
            return;
        }

        $emailTemplateMorphClass = (new EmailTemplate())->getMorphClass();

        $files = [];

        foreach (Arr::wrap($this->getRawState()) as $key => $file) {
            $attachment = is_string($file) ? $this->findAttachment($file) : null;

            $isAnotherEmailTemplatesAttachment = ($attachment?->model_type === $emailTemplateMorphClass)
                && (! (($record instanceof EmailTemplate) && ($attachment->model_id === $record->getKey())));

            if (! $isAnotherEmailTemplatesAttachment) {
                $files[$key] = $file;

                continue;
            }

            $copy = $attachment->copy($record, $this->getCollection(), $this->getDiskName());

            $files[$copy->uuid] = $copy->uuid;
        }

        $this->rawState($files);
    }
}
