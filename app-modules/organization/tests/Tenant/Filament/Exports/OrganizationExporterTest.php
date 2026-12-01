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
            'domains' => [['domain' => 'acme.com'], ['domain' => 'acme.org']],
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
            'domains' => 'Domains',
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
        'acme.com|acme.org',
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

it('exports blank domains when the organization has none', function (): void {
    $organization = Organization::factory()->create(['domains' => null]);

    $exporter = new OrganizationExporter(
        export: new Export(),
        columnMap: ['domains' => 'Domains'],
        options: [],
    );

    expect($exporter($organization)[0])->toBeEmpty();
});
