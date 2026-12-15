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

use AdvisingApp\Ai\Models\CustomerAdvisor;
use AdvisingApp\Prospect\Database\Seeders\ProspectSourceSeeder;
use AdvisingApp\Prospect\Database\Seeders\ProspectStatusSeeder;
use AdvisingApp\Prospect\Models\Prospect;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\postJson;
use function Pest\Laravel\seed;
use function Pest\Laravel\withHeader;

$email = 'new.prospect@example.com';

$registrationData = fn (array $overrides = []): array => [
    'email' => $email,
    'first_name' => 'Jane',
    'last_name' => 'Smith',
    ...$overrides,
];

$registerProspect = fn (CustomerAdvisor $advisor, array $data): TestResponse => postJson(URL::signedRoute(
    name: 'widgets.ai.customer-advisors.api.register-prospect',
    parameters: ['advisor' => $advisor],
), $data);

beforeEach(function (): void {
    withHeader('Origin', config('app.url'));

    seed([ProspectStatusSeeder::class, ProspectSourceSeeder::class]);

    Notification::fake();
});

it('registers a prospect without a phone number when no `mobile` is given', function (array $mobile) use ($email, $registrationData, $registerProspect): void {
    $advisor = CustomerAdvisor::factory()->create(['is_embed_enabled' => true]);

    expect(Prospect::query()->whereRelation('emailAddresses', 'address', $email)->exists())->toBeFalse();

    $registerProspect($advisor, $registrationData($mobile))->assertSuccessful();

    $prospect = Prospect::query()->whereRelation('emailAddresses', 'address', $email)->sole();

    expect($prospect->phoneNumbers()->count())->toBe(0)
        ->and($prospect->primary_phone_id)->toBeNull();
})->with([
    'mobile missing' => [[]],
    'mobile empty' => [['mobile' => '']],
]);

it('registers a prospect with `mobile` as its primary phone number', function () use ($email, $registrationData, $registerProspect): void {
    $advisor = CustomerAdvisor::factory()->create(['is_embed_enabled' => true]);

    $registerProspect($advisor, $registrationData(['mobile' => '+14155552671']))->assertSuccessful();

    $prospect = Prospect::query()->whereRelation('emailAddresses', 'address', $email)->sole();

    expect($prospect->phoneNumbers()->count())->toBe(1)
        ->and($prospect->primaryPhoneNumber->number)->toBe('+14155552671')
        ->and($prospect->primaryPhoneNumber->type)->toBe('Mobile');
});
