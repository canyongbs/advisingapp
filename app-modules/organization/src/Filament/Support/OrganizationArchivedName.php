<?php

namespace AdvisingApp\Organization\Filament\Support;

use AdvisingApp\Organization\Models\Organization;
use Illuminate\Contracts\View\View;

class OrganizationArchivedName
{
    public static function format(Organization $organization, string $name): string | View
    {
        if ($organization->isArchived()) {
            return view('organization::filament.archived-name', ['name' => $name]);
        }

        return $name;
    }
}
