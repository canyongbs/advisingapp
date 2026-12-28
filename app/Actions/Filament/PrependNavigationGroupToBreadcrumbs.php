<?php

namespace App\Actions\Filament;

use Filament\Pages\Page;
use Filament\Resources\Pages\Page as ResourcePage;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Contracts\Support\Htmlable;

class PrependNavigationGroupToBreadcrumbs
{
    /**
     * @param  array<string | Htmlable>  $breadcrumbs
     *
     * @return array<string | Htmlable>
     */
    public function __invoke(Page $page, array $breadcrumbs): array
    {
        if (blank($breadcrumbs)) {
            return $breadcrumbs;
        }

        $owner = $page::class;

        if ($page instanceof ResourcePage) {
            $owner = $page::getResource();

            while ($parentResource = $owner::getParentResourceRegistration()?->getParentResource()) {
                $owner = $parentResource;
            }
        }

        $cluster = $owner::getCluster();

        $group = filled($cluster) ? $cluster::getNavigationGroup() : $owner::getNavigationGroup();

        $label = match (true) {
            $group instanceof HasLabel => $group->getLabel(),
            is_string($group) => $group,
            default => null,
        };

        if (blank($label)) {
            return $breadcrumbs;
        }

        return [$label, ...$breadcrumbs];
    }
}
