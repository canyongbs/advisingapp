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
