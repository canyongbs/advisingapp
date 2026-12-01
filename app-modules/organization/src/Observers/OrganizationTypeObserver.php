<?php

namespace AdvisingApp\Organization\Observers;

use AdvisingApp\Organization\Models\OrganizationType;

class OrganizationTypeObserver
{
    public function saved(OrganizationType $organizationType): void
    {
        if (! $organizationType->is_default) {
            return;
        }

        OrganizationType::query()
            ->whereKeyNot($organizationType->getKey())
            ->where('is_default', true)
            ->update(['is_default' => false]);
    }
}
