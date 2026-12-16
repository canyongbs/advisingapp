<?php

namespace AdvisingApp\Form\Actions;

use AdvisingApp\Application\Models\ApplicationFieldSubmission;
use AdvisingApp\Engagement\Models\EngagementFile;
use AdvisingApp\Form\Filament\Blocks\EducatableUploadFormFieldBlock;
use AdvisingApp\Form\Models\FormFieldSubmission;
use AdvisingApp\Form\Models\SubmissibleField;
use AdvisingApp\Form\Models\Submission;
use AdvisingApp\MeetingCenter\Models\EventRegistrationFormFieldSubmission;
use AdvisingApp\MeetingCenter\Models\EventRegistrationFormSubmission;

class CreateEngagementFilesFromEducatableUploads
{
    public function __invoke(Submission $submission): void
    {
        $author = $submission->author;

        if (! $author) {
            return;
        }

        $submissible = $submission->submissible;

        foreach ($submission->fields()->get() as $field) {
            assert($field instanceof SubmissibleField);

            if ($field->type !== EducatableUploadFormFieldBlock::type()) {
                continue;
            }

            $fieldSubmission = $field->pivot; /** @phpstan-ignore property.notFound */
            assert($fieldSubmission instanceof FormFieldSubmission || $fieldSubmission instanceof ApplicationFieldSubmission || $fieldSubmission instanceof EventRegistrationFormFieldSubmission);

            foreach ($fieldSubmission->getMedia('files') as $media) {
                if (is_null($media->created_by_id)) {
                    $media->createdBy()->associate($author);
                    $media->saveQuietly();
                }

                if ($submission instanceof EventRegistrationFormSubmission) {
                    continue;
                }

                $engagementFile = EngagementFile::create([
                    'description' => "Uploaded via form: {$submissible->name} - {$field->label}",
                ]);

                $engagementFileMedia = $engagementFile
                    ->addMediaFromDisk($media->getPathRelativeToRoot(), $media->disk)
                    ->usingFileName($media->file_name)
                    ->preservingOriginal()
                    ->toMediaCollection('file', 's3');

                if (is_null($engagementFileMedia->created_by_id)) {
                    $engagementFileMedia->createdBy()->associate($author);
                    $engagementFileMedia->saveQuietly();
                }

                $author->engagementFiles()->attach($engagementFile);
            }
        }
    }
}
