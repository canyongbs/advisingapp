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

use AdvisingApp\Prospect\Models\Prospect;
use App\Support\AuthenticationCodeRateLimiter;
use Illuminate\Validation\ValidationException;

it('allows the first code request and blocks a rapid second request for the same target', function (): void {
    $rateLimiter = new AuthenticationCodeRateLimiter();

    $prospect = Prospect::factory()->create();

    $rateLimiter->ensureCanRequestCode($prospect, 'application:1');
    $rateLimiter->recordCodeRequest($prospect, 'application:1');

    expect(fn () => $rateLimiter->ensureCanRequestCode($prospect, 'application:1'))
        ->toThrow(ValidationException::class);
});

it('scopes the code-request cooldown per target', function (): void {
    $rateLimiter = new AuthenticationCodeRateLimiter();

    $prospect = Prospect::factory()->create();
    $otherProspect = Prospect::factory()->create();

    $rateLimiter->recordCodeRequest($prospect, 'application:1');

    // Same person, different submissible: not throttled.
    $rateLimiter->ensureCanRequestCode($prospect, 'application:2');

    // Different person, same submissible: not throttled.
    $rateLimiter->ensureCanRequestCode($otherProspect, 'application:1');
})->throwsNoExceptions();

it('atomically allows the first code request and blocks a rapid second request for the same target', function (): void {
    $rateLimiter = new AuthenticationCodeRateLimiter();

    $prospect = Prospect::factory()->create();

    $rateLimiter->attemptCodeRequest($prospect, 'customer-advisor');

    expect(fn () => $rateLimiter->attemptCodeRequest($prospect, 'customer-advisor'))
        ->toThrow(ValidationException::class);
});

it('scopes the atomic code-request cooldown per target and scope', function (): void {
    $rateLimiter = new AuthenticationCodeRateLimiter();

    $prospect = Prospect::factory()->create();
    $otherProspect = Prospect::factory()->create();

    $rateLimiter->attemptCodeRequest($prospect, 'customer-advisor:1');

    // Same person, different scope: not throttled.
    $rateLimiter->attemptCodeRequest($prospect, 'customer-advisor:2');

    // Different person, same scope: not throttled.
    $rateLimiter->attemptCodeRequest($otherProspect, 'customer-advisor:1');
})->throwsNoExceptions();
