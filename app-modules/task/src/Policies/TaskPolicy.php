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

namespace AdvisingApp\Task\Policies;

use AdvisingApp\Authorization\Enums\LicenseType;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\Task\Models\Task;
use App\Concerns\PerformsLicenseChecks;
use App\Models\Authenticatable;
use App\Policies\Contracts\PerformsChecksBeforeAuthorization;
use Illuminate\Auth\Access\Response;

class TaskPolicy implements PerformsChecksBeforeAuthorization
{
    use PerformsLicenseChecks;

    public function before(Authenticatable $authenticatable): ?Response
    {
        if (! is_null($response = $this->hasAnyLicense($authenticatable, [LicenseType::RetentionCrm, LicenseType::RecruitmentCrm]))) {
            return $response;
        }

        return null;
    }

    public function viewAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'task.view-any',
            denyResponse: 'You do not have permission to view tasks.'
        );
    }

    public function view(Authenticatable $authenticatable, Task $task): Response
    {
        if (! $authenticatable->hasLicense($task->concern?->getLicenseType())) {
            return Response::deny('You do not have permission to view this task.');
        }

        return $authenticatable->canOrElse(
            abilities: ['task.*.view'],
            denyResponse: 'You do not have permission to view this task.'
        );
    }

    public function create(Authenticatable $authenticatable, ?Prospect $prospect = null): Response
    {
        if ($prospect?->isLockedByConversion()) {
            return Response::deny('You cannot create tasks for a Prospect that has been converted to a Student.');
        }

        return $authenticatable->canOrElse(
            abilities: 'task.create',
            denyResponse: 'You do not have permission to create tasks.'
        );
    }

    public function update(Authenticatable $authenticatable, Task $task): Response
    {
        if ($task->concern_type === (new Prospect())->getMorphClass() && $task->concern?->isLockedByConversion()) {
            return Response::deny('You cannot edit this task as the related Prospect has been converted to a Student.');
        }

        if (! $authenticatable->hasLicense($task->concern?->getLicenseType())) {
            return Response::deny('You do not have permission to update this task.');
        }

        if ($authenticatable->getKey() !== $task->assigned_to && $authenticatable->getKey() !== $task->created_by) {
            return Response::deny('You do not have permission to update this task.');
        }

        return $authenticatable->canOrElse(
            abilities: ['task.*.update'],
            denyResponse: 'You do not have permission to update this task.'
        );
    }

    public function delete(Authenticatable $authenticatable, Task $task): Response
    {
        if (! $authenticatable->hasLicense($task->concern?->getLicenseType())) {
            return Response::deny('You do not have permission to delete this task.');
        }

        return $authenticatable->canOrElse(
            abilities: ['task.*.delete'],
            denyResponse: 'You do not have permission to delete this task.'
        );
    }

    public function deleteAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['task.*.delete'],
            denyResponse: 'You do not have permission to delete any task.'
        );
    }

    public function restore(Authenticatable $authenticatable, Task $task): Response
    {
        if (! $authenticatable->hasLicense($task->concern?->getLicenseType())) {
            return Response::deny('You do not have permission to restore this task.');
        }

        return $authenticatable->canOrElse(
            abilities: ['task.*.restore'],
            denyResponse: 'You do not have permission to restore this task.'
        );
    }

    public function restoreAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['task.*.restore'],
            denyResponse: 'You do not have permission to restore any task.'
        );
    }

    public function forceDelete(Authenticatable $authenticatable, Task $task): Response
    {
        if (! $authenticatable->hasLicense($task->concern?->getLicenseType())) {
            return Response::deny('You do not have permission to permanently delete this task.');
        }

        return $authenticatable->canOrElse(
            abilities: ['task.*.force-delete'],
            denyResponse: 'You do not have permission to permanently delete this task.'
        );
    }

    public function forceDeleteAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['task.*.force-delete'],
            denyResponse: 'You do not have permission to permanently delete any task.'
        );
    }
}
