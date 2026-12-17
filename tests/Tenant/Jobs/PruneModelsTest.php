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

use AdvisingApp\Audit\Models\Audit;
use AdvisingApp\Audit\Settings\AuditSettings;
use AdvisingApp\Form\Models\Secret;
use App\Features\PasswordFormFieldFeature;
use App\Jobs\PruneModels;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;

it('prunes stale records and keeps recent ones', function (): void {
    $stale = Audit::factory()->create();
    Audit::query()->whereKey($stale->getKey())->update([
        'created_at' => now()->subDays(app(AuditSettings::class)->retention_duration_in_days + 1),
    ]);

    $recent = Audit::factory()->create();

    expect(Audit::query()->whereKey($stale->getKey())->exists())->toBeTrue();

    (new PruneModels())->handle();

    expect(Audit::query()->whereKey($stale->getKey())->exists())->toBeFalse()
        ->and(Audit::query()->whereKey($recent->getKey())->exists())->toBeTrue();
});

it('reports a failing model and still prunes the rest', function (): void {
    Exceptions::fake();

    $job = new class () extends PruneModels {
        public bool $laterPrunerRan = false;

        protected function pruners(): array
        {
            return [
                fn (): int => throw new RuntimeException('prune failed'),
                function (): int {
                    $this->laterPrunerRan = true;

                    return 0;
                },
            ];
        }
    };

    $job->handle();

    expect($job->laterPrunerRan)->toBeTrue();

    Exceptions::assertReported(fn (RuntimeException $throw): bool => $throw->getMessage() === 'prune failed');
});

it('prunes stale unattached secrets and keeps recent or attached secrets', function (): void {
    PasswordFormFieldFeature::activate();

    $stale = Secret::factory()->create();
    $recent = Secret::factory()->create();
    $attached = Secret::factory()->create();

    Secret::query()->whereKey($stale->getKey())->update([
        'updated_at' => now()->subDays(2),
    ]);
    Secret::query()->whereKey($attached->getKey())->update([
        'related_id' => (string) Str::uuid(),
        'related_type' => 'form_field_submission',
        'updated_at' => now()->subDays(2),
    ]);

    expect(Secret::query()->whereKey($stale->getKey())->exists())->toBeTrue();

    (new PruneModels())->handle();

    expect(Secret::query()->whereKey($stale->getKey())->exists())->toBeFalse()
        ->and(Secret::query()->whereKey($recent->getKey())->exists())->toBeTrue()
        ->and(Secret::query()->whereKey($attached->getKey())->exists())->toBeTrue();
});

// TODO: Cleanup Task (password-form-field-feature): delete this test after rollout when PasswordFormFieldFeature is cleaned up.
it('does not query secrets before their migration while the password feature is inactive', function (): void {
    PasswordFormFieldFeature::deactivate();

    $secret = new Secret();
    $secret->getConnection()->getSchemaBuilder()->dropIfExists($secret->getTable());

    Exceptions::fake();

    (new PruneModels())->handle();

    Exceptions::assertNothingReported();
});

it('prunes stale unattached secrets and keeps recent or attached secrets', function (): void {
    expect(PasswordFormFieldFeature::active())->toBeTrue();

    $stale = Secret::factory()->create();
    $recent = Secret::factory()->create();
    $attached = Secret::factory()->create();

    Secret::query()->whereKey($stale->getKey())->update([
        'updated_at' => now()->subDays(2),
    ]);
    Secret::query()->whereKey($attached->getKey())->update([
        'related_id' => (string) Str::uuid(),
        'related_type' => 'form_field_submission',
        'updated_at' => now()->subDays(2),
    ]);

    expect(Secret::query()->whereKey($stale->getKey())->exists())->toBeTrue();

    (new PruneModels())->handle();

    expect(Secret::query()->whereKey($stale->getKey())->exists())->toBeFalse()
        ->and(Secret::query()->whereKey($recent->getKey())->exists())->toBeTrue()
        ->and(Secret::query()->whereKey($attached->getKey())->exists())->toBeTrue();
});

it('does not query secrets before their migration while the password feature is inactive', function (): void {
    PasswordFormFieldFeature::deactivate();

    $secret = new Secret();
    $secret->getConnection()->getSchemaBuilder()->dropIfExists($secret->getTable());

    Exceptions::fake();

    (new PruneModels())->handle();

    Exceptions::assertNothingReported();
});
