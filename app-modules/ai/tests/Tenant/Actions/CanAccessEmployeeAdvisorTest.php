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

use AdvisingApp\Ai\Actions\CanAccessEmployeeAdvisor;
use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Authorization\Enums\LicenseType;
use App\Models\Authenticatable;

it('allows a licensed user with the advisor permissions', function (): void {
    $advisor = AiAssistant::factory()->create();

    auth()->guard('web')->setUser(user(
        licenses: LicenseType::ConversationalAi,
        permissions: ['assistant.view-any', 'assistant.*.view'],
    ));

    expect(app(CanAccessEmployeeAdvisor::class)($advisor))->toBeTrue();
});

it('denies a guest', function (): void {
    $advisor = AiAssistant::factory()->create();

    expect(app(CanAccessEmployeeAdvisor::class)($advisor))->toBeFalse();
});

it('denies a user without a Conversational AI license', function (): void {
    $advisor = AiAssistant::factory()->create();

    auth()->guard('web')->setUser(user(
        permissions: ['assistant.view-any', 'assistant.*.view'],
    ));

    expect(app(CanAccessEmployeeAdvisor::class)($advisor))->toBeFalse();
});

it('denies a user without the advisor permissions', function (array $permissions): void {
    $advisor = AiAssistant::factory()->create();

    auth()->guard('web')->setUser(user(
        licenses: LicenseType::ConversationalAi,
        permissions: $permissions,
    ));

    expect(app(CanAccessEmployeeAdvisor::class)($advisor))->toBeFalse();
})->with([
    'without `assistant.view-any`' => [['assistant.*.view']],
    'without `assistant.*.view`' => [['assistant.view-any']],
]);

describe('confidential advisors', function (): void {
    it('denies a user who has not been given access', function (): void {
        $advisor = AiAssistant::factory()->create(['is_confidential' => true]);

        auth()->guard('web')->setUser(user(
            licenses: LicenseType::ConversationalAi,
            permissions: ['assistant.view-any', 'assistant.*.view'],
        ));

        expect(app(CanAccessEmployeeAdvisor::class)($advisor))->toBeFalse();
    });

    it('allows a user who has been given access', function (): void {
        $advisor = AiAssistant::factory()->create(['is_confidential' => true]);

        $user = user(
            licenses: LicenseType::ConversationalAi,
            permissions: ['assistant.view-any', 'assistant.*.view'],
        );

        $advisor->confidentialAccessUsers()->attach($user);

        auth()->guard('web')->setUser($user);

        expect(app(CanAccessEmployeeAdvisor::class)($advisor))->toBeTrue();
    });

    it('allows a super admin', function (): void {
        $advisor = AiAssistant::factory()->create(['is_confidential' => true]);

        auth()->guard('web')->setUser(user(
            licenses: LicenseType::ConversationalAi,
            roles: Authenticatable::SUPER_ADMIN_ROLE,
        ));

        expect(app(CanAccessEmployeeAdvisor::class)($advisor))->toBeTrue();
    });
});
