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

use App\Enums\WorkerDrainReason;
use App\Support\Ecs\WorkerDrainState;
use Illuminate\Support\Facades\File;

// Per process, so parallel test workers do not share drain state.
$directory = sys_get_temp_dir() . '/worker-drain-state-' . getmypid();

beforeEach(function () use ($directory): void {
    File::deleteDirectory($directory);
    File::ensureDirectoryExists($directory);
});

afterEach(function () use ($directory): void {
    File::deleteDirectory($directory);
});

it('records a drain in the file the worker healthcheck looks for', function () use ($directory): void {
    $state = new WorkerDrainState($directory);

    expect($state->isDraining())->toBeFalse()
        ->and(is_file($directory . '/' . WorkerDrainState::FILENAME))->toBeFalse();

    $state->start(WorkerDrainReason::Deployment);

    expect($state->isDraining())->toBeTrue()
        ->and($state->reason())->toBe(WorkerDrainReason::Deployment)
        ->and($state->isProtectionReleased())->toBeFalse()
        ->and(is_file($directory . '/' . WorkerDrainState::FILENAME))->toBeTrue();
});

it('remembers that protection was released while keeping the reason', function () use ($directory): void {
    $state = new WorkerDrainState($directory);
    $state->start(WorkerDrainReason::ScaleIn);

    $state->markProtectionReleased();

    expect($state->isProtectionReleased())->toBeTrue()
        ->and($state->reason())->toBe(WorkerDrainReason::ScaleIn);
});

it('does not record a release when not draining', function () use ($directory): void {
    $state = new WorkerDrainState($directory);

    $state->markProtectionReleased();

    expect($state->isDraining())->toBeFalse()
        ->and($state->isProtectionReleased())->toBeFalse();
});

it('records that the release has started without counting it as released', function () use ($directory): void {
    $state = new WorkerDrainState($directory);
    $state->start(WorkerDrainReason::Manual);

    expect($state->isProtectionReleaseStarted())->toBeFalse();

    $state->markProtectionReleaseStarted();

    expect($state->isProtectionReleaseStarted())->toBeTrue()
        ->and($state->isProtectionReleased())->toBeFalse()
        ->and($state->reason())->toBe(WorkerDrainReason::Manual);

    $state->markProtectionReleased();

    expect($state->isProtectionReleaseStarted())->toBeTrue()
        ->and($state->isProtectionReleased())->toBeTrue();
});

it('keeps the previous state and throws when a new one cannot be written', function () use ($directory): void {
    $state = new WorkerDrainState($directory);
    $state->start(WorkerDrainReason::Manual);

    // The state is written to a temporary file beside the drain file first, which a read-only directory prevents.
    chmod($directory, 0555);

    try {
        expect(fn () => $state->markProtectionReleaseStarted())->toThrow(RuntimeException::class)
            ->and($state->reason())->toBe(WorkerDrainReason::Manual)
            ->and($state->isProtectionReleaseStarted())->toBeFalse();
    } finally {
        chmod($directory, 0755);
    }
})->skip(fn (): bool => posix_geteuid() === 0, 'Root can write to a read-only directory.');

it('leaves no temporary file behind', function () use ($directory): void {
    $state = new WorkerDrainState($directory);
    $state->start(WorkerDrainReason::Manual);
    $state->markProtectionReleased();

    expect(glob($directory . '/*.tmp'))->toBe([]);
});

it('stops draining when cleared', function () use ($directory): void {
    $state = new WorkerDrainState($directory);
    $state->start(WorkerDrainReason::Manual);

    $state->clear();

    expect($state->isDraining())->toBeFalse()
        ->and(is_file($directory . '/' . WorkerDrainState::FILENAME))->toBeFalse();
});

describe('drain age', function () use ($directory): void {
    it('keeps the drain start time when protection is released', function () use ($directory): void {
        $state = new WorkerDrainState($directory);
        $state->start(WorkerDrainReason::Deployment);

        $startedAt = now()->subMinutes(10)->getTimestamp();
        touch($directory . '/' . WorkerDrainState::FILENAME, $startedAt);

        $state->markProtectionReleased();

        expect($state->isProtectionReleased())->toBeTrue()
            ->and($state->startedAt()?->getTimestamp())->toBe($startedAt);
    });

    it('is overdue once it has drained longer than the healthcheck allows', function (int $minutesAgo, bool $isOverdue) use ($directory): void {
        $state = new WorkerDrainState($directory);
        $state->start(WorkerDrainReason::ScaleIn);

        touch($directory . '/' . WorkerDrainState::FILENAME, now()->subMinutes($minutesAgo)->getTimestamp());

        expect($state->isOverdue())->toBe($isOverdue);
    })->with([
        'within the limit' => [29, false],
        'past the limit' => [31, true],
    ]);

    it('is not overdue when not draining', function () use ($directory): void {
        expect((new WorkerDrainState($directory))->isOverdue())->toBeFalse();
    });

    it('ages the drain past the healthcheck limit when the task is to be replaced', function () use ($directory): void {
        $state = new WorkerDrainState($directory);
        $state->start(WorkerDrainReason::ScaleIn);
        $state->markProtectionReleased();

        $state->markForReplacement();

        expect($state->isAwaitingReplacement())->toBeTrue()
            ->and($state->isOverdue())->toBeTrue()
            ->and($state->reason())->toBe(WorkerDrainReason::ScaleIn)
            ->and($state->isProtectionReleased())->toBeTrue()
            ->and($state->isProtectionReleaseStarted())->toBeTrue();
    });

    it('does not mark a task for replacement when not draining', function () use ($directory): void {
        $state = new WorkerDrainState($directory);

        $state->markForReplacement();

        expect($state->isDraining())->toBeFalse()
            ->and($state->isAwaitingReplacement())->toBeFalse();
    });
});

describe('drain lock', function () use ($directory): void {
    /**
     * Whether another process could take the drain lock now, tried through a separate handle, which `flock` treats as
     * a separate holder.
     */
    $isLockFree = function () use ($directory): bool {
        $handle = fopen($directory . '/' . WorkerDrainState::LOCK_FILENAME, 'r');

        assert($handle !== false);

        try {
            return flock($handle, LOCK_EX | LOCK_NB);
        } finally {
            fclose($handle);
        }
    };

    it('holds the lock while the callback runs', function () use ($directory, $isLockFree): void {
        $state = new WorkerDrainState($directory);

        expect($state->whileLocked(fn (): bool => $isLockFree()))->toBeFalse()
            ->and($isLockFree())->toBeTrue();
    });

    it('holds the lock through a lock file it cannot write to', function () use ($directory, $isLockFree): void {
        // As when `ecs:worker-drain` created the file as root under ECS Exec and it has not been given to the app user.
        touch($directory . '/' . WorkerDrainState::LOCK_FILENAME);
        chmod($directory . '/' . WorkerDrainState::LOCK_FILENAME, 0444);

        $state = new WorkerDrainState($directory);

        expect($state->whileLocked(fn (): bool => $isLockFree()))->toBeFalse();
    });

    it('throws instead of running the callback unlocked when the lock cannot be opened', function () use ($directory): void {
        $state = new WorkerDrainState($directory . '/missing');

        $hasRun = false;

        expect(function () use ($state, &$hasRun): void {
            $state->whileLocked(function () use (&$hasRun): void {
                $hasRun = true;
            });
        })->toThrow(RuntimeException::class)
            ->and($hasRun)->toBeFalse();
    });
});
