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

namespace AdvisingApp\Ai\Policies;

use AdvisingApp\Ai\Models\PromptType;
use AdvisingApp\Authorization\Enums\LicenseType;
use App\Concerns\PerformsLicenseChecks;
use App\Models\Authenticatable;
use App\Policies\Contracts\PerformsChecksBeforeAuthorization;
use Filament\Support\Authorization\DenyResponse;
use Illuminate\Auth\Access\Response;

class PromptTypePolicy implements PerformsChecksBeforeAuthorization
{
    use PerformsLicenseChecks;

    public function before(Authenticatable $authenticatable): ?Response
    {
        if (! is_null($response = $this->hasLicenses($authenticatable, LicenseType::ConversationalAi))) {
            return $response;
        }

        return null;
    }

    public function viewAny(Authenticatable $authenticatable): Response
    {
        if ($authenticatable->isAiAdmin()) {
            return Response::allow();
        }

        return $authenticatable->canOrElse(
            abilities: 'settings.view-any',
            denyResponse: 'You do not have permission to view prompt types.'
        );
    }

    public function view(Authenticatable $authenticatable, PromptType $promptType): Response
    {
        if ($authenticatable->isAiAdmin()) {
            return Response::allow();
        }

        return $authenticatable->canOrElse(
            abilities: ['settings.*.view'],
            denyResponse: 'You do not have permission to view this prompt type.'
        );
    }

    public function create(Authenticatable $authenticatable): Response
    {
        if ($authenticatable->isAiAdmin()) {
            return Response::allow();
        }

        return $authenticatable->canOrElse(
            abilities: 'settings.create',
            denyResponse: 'You do not have permission to create prompt types.'
        );
    }

    public function update(Authenticatable $authenticatable, PromptType $promptType): Response
    {
        if ($promptType->prompts()->where('is_smart', true)->exists()) {
            return Response::deny('The prompt type cannot be updated because it has a smart prompt.');
        }

        if ($authenticatable->isAiAdmin()) {
            return Response::allow();
        }

        return $authenticatable->canOrElse(
            abilities: ['settings.*.update'],
            denyResponse: 'You do not have permission to update this prompt type.'
        );
    }

    /**
     * Reuses the `prompts_including_confidential_exists` attribute loaded by the prompt types table,
     * so checking each table row or bulk-selected record does not run an extra query.
     */
    public function delete(Authenticatable $authenticatable, PromptType $promptType): Response
    {
        $hasAssociatedPrompts = array_key_exists('prompts_including_confidential_exists', $promptType->getAttributes())
            ? (bool) $promptType->getAttribute('prompts_including_confidential_exists')
            : $promptType->promptsIncludingConfidential()->exists();

        if ($hasAssociatedPrompts) {
            return DenyResponse::make('associated_with_prompt', message: fn (int $failureCount, int $totalCount): string => match (true) {
                $failureCount === 1 && $totalCount === 1 => 'The prompt type cannot be deleted because it is associated with a prompt.',
                $failureCount === $totalCount => 'All selected prompt types are associated with prompts, so cannot be deleted.',
                $failureCount === 1 => 'One of the selected prompt types is associated with a prompt, so cannot be deleted.',
                default => "{$failureCount} of the selected prompt types are associated with prompts, so cannot be deleted.",
            });
        }

        if ($authenticatable->isAiAdmin()) {
            return Response::allow();
        }

        return $authenticatable->canOrElse(
            abilities: ['settings.*.delete'],
            denyResponse: 'You do not have permission to delete this prompt type.'
        );
    }

    public function deleteAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['settings.*.delete'],
            denyResponse: 'You do not have permission to delete any prompt type.'
        );
    }

    public function restore(Authenticatable $authenticatable, PromptType $promptType): Response
    {
        if ($authenticatable->isAiAdmin()) {
            return Response::allow();
        }

        return $authenticatable->canOrElse(
            abilities: ['settings.*.restore'],
            denyResponse: 'You do not have permission to restore this prompt type.'
        );
    }

    public function restoreAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['settings.*.restore'],
            denyResponse: 'You do not have permission to restore any prompt type.'
        );
    }

    public function forceDelete(Authenticatable $authenticatable, PromptType $promptType): Response
    {
        if ($promptType->promptsIncludingConfidential()->exists()) {
            return Response::deny('The prompt type cannot be deleted because it is associated with a prompt.');
        }

        if ($authenticatable->isAiAdmin()) {
            return Response::allow();
        }

        return $authenticatable->canOrElse(
            abilities: ['settings.*.force-delete'],
            denyResponse: 'You do not have permission to permanently delete this prompt type.'
        );
    }

    public function forceDeleteAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['settings.*.force-delete'],
            denyResponse: 'You do not have permission to permanently delete any prompt type.'
        );
    }
}
