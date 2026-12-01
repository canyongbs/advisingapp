<?php

use AdvisingApp\Organization\Filament\Imports\OrganizationImporter;
use AdvisingApp\Organization\Models\Organization;
use AdvisingApp\Organization\Models\OrganizationIndustry;
use AdvisingApp\Organization\Models\OrganizationType;
use App\Models\Import;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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
