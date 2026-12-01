<?php

use AdvisingApp\Organization\Filament\Exports\OrganizationExporter;
use AdvisingApp\Organization\Models\Organization;
use AdvisingApp\Organization\Models\OrganizationIndustry;
use AdvisingApp\Organization\Models\OrganizationType;
use App\Models\Export;

it('exports all organization fields with the industry and type names', function (): void {
    $organization = Organization::factory()
        ->for(OrganizationIndustry::factory()->state(['name' => 'Technology']), 'industry')
        ->for(OrganizationType::factory()->state(['name' => 'Partner']), 'type')
        ->create([
            'name' => 'Acme Corporation',
            'email' => 'info@acme.com',
            'phone_number' => '+15555555555',
            'website' => 'https://www.acme.com',
            'description' => 'A description of the organization.',
            'number_of_employees' => 250,
            'address' => '123 Main St.',
            'city' => 'Springfield',
            'state' => 'IL',
            'postalcode' => '62704',
            'country' => 'United States',
            'linkedin_url' => 'https://www.linkedin.com/company/acme',
            'facebook_url' => 'https://www.facebook.com/acme',
            'twitter_url' => 'https://twitter.com/acme',
        ]);

    $exporter = new OrganizationExporter(
        export: new Export(),
        columnMap: [
            'name' => 'Name',
            'email' => 'Email',
            'phone_number' => 'Phone Number',
            'website' => 'Website',
            'industry.name' => 'Industry',
            'type.name' => 'Type',
            'description' => 'Description',
            'number_of_employees' => 'Number of Employees',
            'address' => 'Address',
            'city' => 'City',
            'state' => 'State',
            'postalcode' => 'Postal Code',
            'country' => 'Country',
            'linkedin_url' => 'LinkedIn URL',
            'facebook_url' => 'Facebook URL',
            'twitter_url' => 'Twitter URL',
        ],
        options: [],
    );

    expect($exporter($organization))->toEqual([
        'Acme Corporation',
        'info@acme.com',
        '+15555555555',
        'https://www.acme.com',
        'Technology',
        'Partner',
        'A description of the organization.',
        250,
        '123 Main St.',
        'Springfield',
        'IL',
        '62704',
        'United States',
        'https://www.linkedin.com/company/acme',
        'https://www.facebook.com/acme',
        'https://twitter.com/acme',
    ]);
});

it('exports a blank industry and type when the organization has none', function (): void {
    $organization = Organization::factory()->create([
        'industry_id' => null,
        'type_id' => null,
    ]);

    $exporter = new OrganizationExporter(
        export: new Export(),
        columnMap: ['industry.name' => 'Industry', 'type.name' => 'Type'],
        options: [],
    );

    $row = $exporter($organization);

    expect($row[0])->toBeEmpty()
        ->and($row[1])->toBeEmpty();
});
