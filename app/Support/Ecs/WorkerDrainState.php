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

namespace App\Support\Ecs;

use App\Enums\WorkerDrainReason;
use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Task-local record that this worker task is draining: it takes no new jobs, finishes the ones it has, then releases
 * its ECS scale-in protection so ECS can stop it.
 */
class WorkerDrainState
{
    // The worker healthcheck in the ECS task definitions passes while this file exists, so keep the name in step.
    public const string FILENAME = 'advisingapp-worker-draining';

    public const string LOCK_FILENAME = 'advisingapp-worker-draining.lock';

    // The healthcheck stops passing once the file is this old, so ECS replaces a task whose drain is stuck.
    public const int MAX_DRAIN_MINUTES = 30;

    public function __construct(
        private readonly ?string $directory = null,
    ) {}

    public function isDraining(): bool
    {
        return $this->reason() !== null;
    }

    public function reason(): ?WorkerDrainReason
    {
        $reason = $this->read()['reason'] ?? null;

        return is_string($reason) ? WorkerDrainReason::tryFrom($reason) : null;
    }

    public function isProtectionReleased(): bool
    {
        return ($this->read()['protection_released'] ?? false) === true;
    }

    /**
     * True from just before protection is released, so a release whose outcome was never recorded still counts.
     */
    public function isProtectionReleaseStarted(): bool
    {
        $state = $this->read();

        return (($state['protection_release_started'] ?? false) === true) || (($state['protection_released'] ?? false) === true);
    }

    public function isAwaitingReplacement(): bool
    {
        return ($this->read()['awaiting_replacement'] ?? false) === true;
    }

    public function startedAt(): ?CarbonImmutable
    {
        $path = $this->path();

        clearstatcache(true, $path);

        $modifiedAt = @filemtime($path);

        return $modifiedAt === false ? null : CarbonImmutable::createFromTimestamp($modifiedAt);
    }

    public function isOverdue(): bool
    {
        return $this->startedAt()?->addMinutes(self::MAX_DRAIN_MINUTES)->isPast() ?? false;
    }

    public function start(WorkerDrainReason $reason, ?CarbonImmutable $startedAt = null): void
    {
        $this->write(['reason' => $reason->value, 'protection_released' => false], $startedAt);
    }

    public function markProtectionReleaseStarted(): void
    {
        $this->update(protectionReleaseStarted: true, protectionReleased: $this->isProtectionReleased());
    }

    public function markProtectionReleased(): void
    {
        $this->update(protectionReleaseStarted: true, protectionReleased: true);
    }

    /**
     * Ages the drain past the healthcheck limit, so ECS replaces the task now rather than once the limit is reached.
     */
    public function markForReplacement(): void
    {
        $reason = $this->reason();

        if ($reason === null) {
            return;
        }

        $this->write([
            'reason' => $reason->value,
            'protection_released' => $this->isProtectionReleased(),
            'protection_release_started' => $this->isProtectionReleaseStarted(),
            'awaiting_replacement' => true,
        ], CarbonImmutable::now()->subMinutes(self::MAX_DRAIN_MINUTES + 1));
    }

    /**
     * Throws when the drain file is still there afterwards, so a caller never goes on as if the drain had ended.
     */
    public function clear(): void
    {
        $path = $this->path();

        if ((! @unlink($path)) && is_file($path)) {
            throw new RuntimeException("The worker drain file [{$path}] could not be removed.");
        }
    }

    /**
     * Holds this task's drain lock, so the drain watcher and `ecs:worker-drain` (separate processes) cannot change the
     * drain at the same time. Throws rather than running the callback unlocked.
     *
     * @template TReturn
     *
     * @param callable(): TReturn $callback
     *
     * @return TReturn
     */
    public function whileLocked(callable $callback): mixed
    {
        $lockPath = ($this->directory ?? sys_get_temp_dir()) . '/' . self::LOCK_FILENAME;

        // A lock file created as root under ECS Exec is only the app user's once it has been chowned, and `flock` works
        // on a read-only handle too.
        $handle = @fopen($lockPath, 'c') ?: @fopen($lockPath, 'r');

        if ($handle === false) {
            throw new RuntimeException("The worker drain lock [{$lockPath}] could not be opened.");
        }

        $this->giveToAppUser($lockPath);

        try {
            if (! flock($handle, LOCK_EX)) {
                throw new RuntimeException("The worker drain lock [{$lockPath}] could not be acquired.");
            }

            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function read(): array
    {
        $path = $this->path();

        if (! is_file($path)) {
            return [];
        }

        $contents = @file_get_contents($path);

        if ($contents === false) {
            return [];
        }

        $state = json_decode($contents, associative: true);

        return is_array($state) ? $state : [];
    }

    /**
     * Rewrites a drain under way, keeping its start time: the healthcheck times the drain from the file's modification
     * time.
     */
    private function update(bool $protectionReleaseStarted, bool $protectionReleased): void
    {
        $reason = $this->reason();

        if ($reason === null) {
            return;
        }

        $this->write([
            'reason' => $reason->value,
            'protection_released' => $protectionReleased,
            'protection_release_started' => $protectionReleaseStarted,
            'awaiting_replacement' => $this->isAwaitingReplacement(),
        ], $this->startedAt());
    }

    /**
     * Writes the whole state to a temporary file and renames it over the drain file, so a failed or interrupted write
     * leaves the previous state in place rather than a truncated file. Throws when the state could not be written, so a
     * caller never goes on as if the drain had been recorded.
     *
     * @param array{reason: string, protection_released: bool, protection_release_started?: bool, awaiting_replacement?: bool} $state
     */
    private function write(array $state, ?CarbonImmutable $modifiedAt = null): void
    {
        $path = $this->path();
        $temporaryPath = $path . '.' . getmypid() . '.tmp';
        $contents = json_encode($state, JSON_THROW_ON_ERROR);

        try {
            if (@file_put_contents($temporaryPath, $contents) !== strlen($contents)) {
                throw new RuntimeException("The worker drain file [{$path}] could not be written.");
            }

            $this->giveToAppUser($temporaryPath);

            if ($modifiedAt !== null) {
                @touch($temporaryPath, $modifiedAt->getTimestamp());
            }

            if (! @rename($temporaryPath, $path)) {
                throw new RuntimeException("The worker drain file [{$path}] could not be replaced.");
            }
        } finally {
            @unlink($temporaryPath);
        }
    }

    /**
     * ECS Exec runs commands as root, but the drain watcher runs as the app user and must still rewrite, remove and
     * lock these files.
     */
    private function giveToAppUser(string $path): void
    {
        if (posix_geteuid() !== 0) {
            return;
        }

        $appUserId = fileowner(base_path());

        if ($appUserId !== false) {
            @chown($path, $appUserId);
        }
    }

    private function path(): string
    {
        return ($this->directory ?? sys_get_temp_dir()) . '/' . self::FILENAME;
    }
}
