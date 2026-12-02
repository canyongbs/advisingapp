<?php

namespace AdvisingApp\Organization\Support;

use AdvisingApp\Organization\Models\Organization;
use Illuminate\Support\Str;

class OrganizationEmailDomainLookup
{
    /**
     * @var array<string, string>|null
     */
    private ?array $organizationIdsByDomain = null;

    /**
     * @return array<int, string>
     */
    public function domains(?Organization $organization = null): array
    {
        $organizationIdsByDomain = $this->organizationIdsByDomain();

        if (! $organization) {
            return array_keys($organizationIdsByDomain);
        }

        return array_keys(array_filter(
            $organizationIdsByDomain,
            fn (string $organizationId): bool => $organizationId === $organization->getKey(),
        ));
    }

    /**
     * @param iterable<string> $addresses
     */
    public function find(iterable $addresses): ?string
    {
        $organizationIdsByDomain = $this->organizationIdsByDomain();

        foreach ($addresses as $address) {
            $organizationId = $organizationIdsByDomain[Str::lower(Str::afterLast($address, '@'))] ?? null;

            if (filled($organizationId)) {
                return $organizationId;
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private function organizationIdsByDomain(): array
    {
        return $this->organizationIdsByDomain ??= Organization::query()
            ->withoutArchived()
            ->get(['id', 'domains'])
            ->flatMap(fn (Organization $organization): array => collect($organization->domains)
                ->mapWithKeys(fn (array $domain): array => [Str::lower($domain['domain']) => $organization->getKey()])
                ->all())
            ->all();
    }
}
