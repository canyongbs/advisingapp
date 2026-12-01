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

use AdvisingApp\Organization\Filament\Imports\OrganizationImporter;
use AdvisingApp\Organization\Models\Organization;
use AdvisingApp\Organization\Models\OrganizationIndustry;
use AdvisingApp\Organization\Models\OrganizationType;
use AdvisingApp\Organization\Support\OrganizationDomainsLock;
use AdvisingApp\Prospect\Models\Prospect;
use App\Features\OrganizationFeature;
use App\Models\Import;
use Filament\Actions\Imports\Exceptions\RowImportFailedException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\mock;

it('creates a new organization with all fields, industry and type', function (): void {
    $industry = OrganizationIndustry::factory()->create(['name' => 'Technology']);
    $type = OrganizationType::factory()->create(['name' => 'Partner']);

    $row = [
        'name' => 'Acme Corporation',
        'email' => 'info@acme.com',
        'phone_number' => '+1 (555) 555-5555',
        'website' => 'https://www.acme.com',
        'industry' => 'Technology',
        'type' => 'Partner',
        'description' => 'A description of the organization.',
        'number_of_employees' => '250',
        'address' => '123 Main St.',
        'city' => 'Springfield',
        'state' => 'IL',
        'postalcode' => '62704',
        'country' => 'United States',
        'linkedin_url' => 'https://www.linkedin.com/company/acme',
        'facebook_url' => 'https://www.facebook.com/acme',
        'twitter_url' => 'https://twitter.com/acme',
    ];

    $import = new Import();
    $import->id = (string) Str::uuid();

    $importer = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($row), array_keys($row)),
        options: [],
    );

    $importer($row);

    $organization = Organization::query()->where('name', 'Acme Corporation')->sole();

    expect($organization)
        ->email->toBe('info@acme.com')
        ->phone_number->toBe('+1 (555) 555-5555')
        ->website->toBe('https://www.acme.com')
        ->industry_id->toBe($industry->getKey())
        ->type_id->toBe($type->getKey())
        ->description->toBe('A description of the organization.')
        ->number_of_employees->toBe(250)
        ->address->toBe('123 Main St.')
        ->city->toBe('Springfield')
        ->state->toBe('IL')
        ->postalcode->toBe('62704')
        ->country->toBe('United States')
        ->linkedin_url->toBe('https://www.linkedin.com/company/acme')
        ->facebook_url->toBe('https://www.facebook.com/acme')
        ->twitter_url->toBe('https://twitter.com/acme');
});

it('updates an existing organization matched by name case-insensitively', function (): void {
    $organization = Organization::factory()->create(['name' => 'ACME', 'city' => 'Old City']);

    $row = ['name' => 'acme', 'city' => 'New City'];

    $import = new Import();
    $import->id = (string) Str::uuid();

    $importer = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($row), array_keys($row)),
        options: [],
    );

    $importer($row);

    expect(Organization::query()->count())->toBe(1)
        ->and($organization->refresh()->city)->toBe('New City');
});

it('resolves the industry and type by name case-insensitively', function (): void {
    $industry = OrganizationIndustry::factory()->create(['name' => 'Finance']);
    $type = OrganizationType::factory()->create(['name' => 'Vendor']);

    $row = ['name' => 'ACME Inc', 'industry' => 'finance', 'type' => 'VENDOR'];

    $import = new Import();
    $import->id = (string) Str::uuid();

    $importer = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($row), array_keys($row)),
        options: [],
    );

    $importer($row);

    expect(Organization::query()->where('name', 'ACME Inc')->sole())
        ->industry_id->toBe($industry->getKey())
        ->type_id->toBe($type->getKey());
});

it('falls back to the default industry and type when the columns are blank on create', function (): void {
    $defaultIndustry = OrganizationIndustry::factory()->create(['is_default' => true]);
    $defaultType = OrganizationType::factory()->create(['is_default' => true]);

    $row = ['name' => 'ACME Inc.', 'industry' => '', 'type' => ''];

    $import = new Import();
    $import->id = (string) Str::uuid();

    $importer = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($row), array_keys($row)),
        options: [],
    );

    $importer($row);

    expect(Organization::query()->where('name', 'ACME Inc.')->sole())
        ->industry_id->toBe($defaultIndustry->getKey())
        ->type_id->toBe($defaultType->getKey());
});

it('keeps the existing industry and type when the columns are blank on update', function (): void {
    $industry = OrganizationIndustry::factory()->create();
    $type = OrganizationType::factory()->create();

    $organization = Organization::factory()
        ->for($industry, 'industry')
        ->for($type, 'type')
        ->create(['name' => 'ACME Inc.']);

    OrganizationIndustry::factory()->create(['is_default' => true]);
    OrganizationType::factory()->create(['is_default' => true]);

    $row = ['name' => 'ACME Inc.', 'industry' => '', 'type' => ''];

    $import = new Import();
    $import->id = (string) Str::uuid();

    $importer = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($row), array_keys($row)),
        options: [],
    );

    $importer($row);

    expect($organization->refresh())
        ->industry_id->toBe($industry->getKey())
        ->type_id->toBe($type->getKey());
});

it('fails the row when the data is invalid', function (array $row): void {
    $import = new Import();
    $import->id = (string) Str::uuid();

    $importer = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($row), array_keys($row)),
        options: [],
    );

    $importer($row);
})->with([
    'name missing' => [['name' => '', 'city' => 'Nowhere']],
    'industry does not exist' => [['name' => 'ACME Inc.', 'industry' => 'Nonexistent Industry']],
    'type does not exist' => [['name' => 'ACME Inc.', 'type' => 'Nonexistent Type']],
])->throws(ValidationException::class);

it('unarchives and updates an archived organization with the same name', function (): void {
    $organization = Organization::factory()->create([
        'name' => 'ACME Inc.',
        'city' => 'Old City',
        'archived_at' => now(),
    ]);

    $row = ['name' => 'ACME Inc.', 'city' => 'New City'];

    $import = new Import();
    $import->id = (string) Str::uuid();

    $importer = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($row), array_keys($row)),
        options: [],
    );

    $importer($row);

    $organization->refresh();

    expect(Organization::query()->count())->toBe(1)
        ->and($organization->isArchived())->toBeFalse()
        ->and($organization->city)->toBe('New City');
});

it('affiliates unaffiliated prospects with an archived organization it unarchives', function (): void {
    // The flag has no activation migration yet, so it is inactive in tests.
    OrganizationFeature::activate();

    $organization = Organization::factory()->create([
        'name' => 'ACME Inc.',
        'domains' => [['domain' => 'acme.edu']],
        'archived_at' => now(),
    ]);

    $prospect = Prospect::factory()->create();
    $prospect->primaryEmailAddress->update(['address' => 'person@acme.edu']);

    $row = ['name' => 'ACME Inc.', 'city' => 'New City'];

    $import = new Import();
    $import->id = (string) Str::uuid();

    $importer = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($row), array_keys($row)),
        options: [],
    );

    $importer($row);

    expect($prospect->refresh()->organization_id)->toBe($organization->getKey());
});

it('affiliates unaffiliated prospects on a new domain of an archived organization it unarchives', function (): void {
    // The flag has no activation migration yet, so it is inactive in tests.
    OrganizationFeature::activate();

    $organization = Organization::factory()->create([
        'name' => 'ACME Inc.',
        'domains' => [['domain' => 'acme.edu']],
        'archived_at' => now(),
    ]);

    $prospect = Prospect::factory()->create();
    $prospect->primaryEmailAddress->update(['address' => 'person@acme.org']);

    $row = ['name' => 'ACME Inc.', 'domains' => 'acme.org'];

    $import = new Import();
    $import->id = (string) Str::uuid();

    $importer = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($row), array_keys($row)),
        options: [],
    );

    $importer($row);

    expect($organization->refresh()->isArchived())->toBeFalse()
        ->and($prospect->refresh()->organization_id)->toBe($organization->getKey());
});

it('imports domains from a pipe- or comma-separated list in lowercase', function (string $domains): void {
    $row = ['name' => 'ACME Inc.', 'domains' => $domains];

    $import = new Import();
    $import->id = (string) Str::uuid();

    $importer = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($row), array_keys($row)),
        options: [],
    );

    $importer($row);

    expect(Organization::query()->where('name', 'ACME Inc.')->sole()->domains)->toBe([
        ['domain' => 'acme.edu'],
        ['domain' => 'acme.org'],
    ]);
})->with([
    'pipe-separated' => ['acme.edu|ACME.org'],
    'comma-separated with spaces' => ['acme.edu, ACME.org '],
]);

it('fails the row when the domains are invalid', function (string $domains): void {
    $row = ['name' => 'ACME Inc.', 'domains' => $domains];

    $import = new Import();
    $import->id = (string) Str::uuid();

    $importer = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($row), array_keys($row)),
        options: [],
    );

    $importer($row);
})->with([
    'not a domain' => ['acme.edu|not a domain'],
    'label ends with a hyphen' => ['acme.edu|acme-.edu'],
    'label starts with a hyphen' => ['acme.edu|sub.-acme.edu'],
    'listed twice in different case' => ['acme.edu|ACME.edu'],
])->throws(ValidationException::class);

it('fails the row when a domain is used by another organization', function (string $domain): void {
    Organization::factory()->create(['domains' => [['domain' => 'acme.edu']]]);

    $row = ['name' => 'ACME Inc.', 'domains' => $domain];

    $import = new Import();
    $import->id = (string) Str::uuid();

    $importer = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($row), array_keys($row)),
        options: [],
    );

    $importer($row);
})->with([
    'same case' => ['acme.edu'],
    'different case' => ['ACME.edu'],
])->throws(RowImportFailedException::class, 'is already in use by another organization');

it('allows an organization to keep its own domains while adding another', function (): void {
    $organization = Organization::factory()->create([
        'name' => 'ACME Inc.',
        'domains' => [['domain' => 'acme.edu']],
    ]);

    $row = ['name' => 'ACME Inc.', 'domains' => 'acme.edu|acme.org'];

    $import = new Import();
    $import->id = (string) Str::uuid();

    $importer = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($row), array_keys($row)),
        options: [],
    );

    $importer($row);

    expect($organization->refresh()->domains)->toBe([
        ['domain' => 'acme.edu'],
        ['domain' => 'acme.org'],
    ]);
});

it('leaves the existing domains unchanged when the domains column is blank', function (): void {
    $organization = Organization::factory()->create([
        'name' => 'ACME Inc.',
        'city' => 'Old City',
        'domains' => [['domain' => 'acme.edu']],
    ]);

    $row = ['name' => 'ACME Inc.', 'domains' => '', 'city' => 'New City'];

    $import = new Import();
    $import->id = (string) Str::uuid();

    $importer = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($row), array_keys($row)),
        options: [],
    );

    $importer($row);

    expect($organization->refresh())
        ->domains->toBe([['domain' => 'acme.edu']])
        ->city->toBe('New City');
});

it('fails the row when a domain was imported for a different organization earlier in the same import', function (): void {
    $import = new Import();
    $import->id = (string) Str::uuid();

    $firstRow = ['name' => 'ACME Inc.', 'domains' => 'acme.edu'];

    $firstImporter = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($firstRow), array_keys($firstRow)),
        options: [],
    );

    $firstImporter($firstRow);

    $secondRow = ['name' => 'Globex Corporation', 'domains' => 'ACME.edu'];

    $secondImporter = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($secondRow), array_keys($secondRow)),
        options: [],
    );

    $secondImporter($secondRow);
})->throws(RowImportFailedException::class, 'is already in use by another organization');

it('allows an organization listed more than once in the same import to keep its domains', function (): void {
    $import = new Import();
    $import->id = (string) Str::uuid();

    $firstRow = ['name' => 'ACME Inc.', 'domains' => 'acme.edu'];

    $firstImporter = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($firstRow), array_keys($firstRow)),
        options: [],
    );

    $firstImporter($firstRow);

    $secondRow = ['name' => 'acme inc.', 'domains' => 'acme.edu|acme.org'];

    $secondImporter = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($secondRow), array_keys($secondRow)),
        options: [],
    );

    $secondImporter($secondRow);

    expect(Organization::query()->sole()->domains)->toBe([
        ['domain' => 'acme.edu'],
        ['domain' => 'acme.org'],
    ]);
});

it('takes the organization domains lock when the domains column is mapped', function (): void {
    mock(OrganizationDomainsLock::class)->shouldReceive('acquire')->once();

    $row = ['name' => 'ACME Inc.', 'domains' => 'acme.edu'];

    $import = new Import();
    $import->id = (string) Str::uuid();

    $importer = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($row), array_keys($row)),
        options: [],
    );

    $importer($row);

    expect(Organization::query()->where('name', 'ACME Inc.')->exists())->toBeTrue();
});

it('does not take the organization domains lock when the domains column is not mapped', function (): void {
    mock(OrganizationDomainsLock::class)->shouldNotReceive('acquire');

    $row = ['name' => 'ACME Inc.'];

    $import = new Import();
    $import->id = (string) Str::uuid();

    $importer = new OrganizationImporter(
        import: $import,
        columnMap: array_combine(array_keys($row), array_keys($row)),
        options: [],
    );

    $importer($row);

    expect(Organization::query()->where('name', 'ACME Inc.')->exists())->toBeTrue();
});
