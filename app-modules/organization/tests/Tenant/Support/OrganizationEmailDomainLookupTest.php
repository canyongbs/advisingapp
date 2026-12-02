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

use AdvisingApp\Organization\Models\Organization;
use AdvisingApp\Organization\Support\OrganizationEmailDomainLookup;

it('finds the organization of an email address domain case-insensitively', function (string $storedDomain, string $address): void {
    $organization = Organization::factory()->create(['domains' => [['domain' => $storedDomain]]]);

    expect(app(OrganizationEmailDomainLookup::class)->find([$address]))->toBe($organization->getKey());
})->with([
    'uppercase address' => ['acme.edu', 'person@ACME.edu'],
    'uppercase stored domain' => ['ACME.edu', 'person@acme.edu'],
]);

it('returns the organization of the first matching address in the order given', function (): void {
    $organization = Organization::factory()->create(['domains' => [['domain' => 'acme.edu']]]);
    $otherOrganization = Organization::factory()->create(['domains' => [['domain' => 'globex.edu']]]);

    $lookup = app(OrganizationEmailDomainLookup::class);

    expect($lookup->find(['person@unmatched.test', 'person@globex.edu', 'person@acme.edu']))->toBe($otherOrganization->getKey())
        ->and($lookup->find(['person@acme.edu', 'person@globex.edu']))->toBe($organization->getKey());
});

it('does not find archived organizations', function (): void {
    Organization::factory()->create(['domains' => [['domain' => 'acme.edu']], 'archived_at' => now()]);

    expect(app(OrganizationEmailDomainLookup::class)->find(['person@acme.edu']))->toBeNull();
});

it('returns null when no address matches', function (): void {
    Organization::factory()->create(['domains' => [['domain' => 'acme.edu']]]);

    expect(app(OrganizationEmailDomainLookup::class)->find(['person@unmatched.test']))->toBeNull();
});

it('lists the lowercased domains of every organization that is not archived', function (): void {
    Organization::factory()->create(['domains' => [['domain' => 'ACME.edu'], ['domain' => 'acme.org']]]);
    Organization::factory()->create(['domains' => [['domain' => 'globex.edu']]]);
    Organization::factory()->create(['domains' => [['domain' => 'initech.edu']], 'archived_at' => now()]);

    expect(app(OrganizationEmailDomainLookup::class)->domains())->toEqualCanonicalizing(['acme.edu', 'acme.org', 'globex.edu']);
});

it('lists the domains of the given organization', function (): void {
    $organization = Organization::factory()->create(['domains' => [['domain' => 'acme.edu'], ['domain' => 'acme.org']]]);
    Organization::factory()->create(['domains' => [['domain' => 'globex.edu']]]);

    expect(app(OrganizationEmailDomainLookup::class)->domains($organization))->toEqualCanonicalizing(['acme.edu', 'acme.org']);
});

it('is resolved as a new instance each time so its domains are never stale', function (): void {
    expect(app(OrganizationEmailDomainLookup::class))->not->toBe(app(OrganizationEmailDomainLookup::class));
});
