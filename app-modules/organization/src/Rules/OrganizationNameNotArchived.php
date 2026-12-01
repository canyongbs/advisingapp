<?php

namespace AdvisingApp\Organization\Rules;

use AdvisingApp\Organization\Models\Organization;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Translation\PotentiallyTranslatedString;

class OrganizationNameNotArchived implements ValidationRule
{
    public function __construct(
        protected ?Organization $ignore = null,
    ) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $archivedOrganizationExists = Organization::query()
            ->onlyArchived()
            ->where('name', $value)
            ->when($this->ignore, fn (Builder $query, Organization $ignore) => $query->whereKeyNot($ignore->getKey()))
            ->exists();

        if ($archivedOrganizationExists) {
            $fail('An archived organization with this name already exists.');
        }
    }
}
