<?php

namespace AdvisingApp\Organization\Observers;

use AdvisingApp\Organization\Models\OrganizationIndustry;

class OrganizationIndustryObserver
{
    public function saved(OrganizationIndustry $organizationIndustry): void
    {
        if (! $organizationIndustry->is_default) {
            return;
        }

        OrganizationIndustry::query()
            ->whereKeyNot($organizationIndustry->getKey())
            ->where('is_default', true)
            ->update(['is_default' => false]);
    }
}
