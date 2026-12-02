<?php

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
