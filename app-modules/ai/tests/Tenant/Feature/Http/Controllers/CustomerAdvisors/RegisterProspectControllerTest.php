<?php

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
