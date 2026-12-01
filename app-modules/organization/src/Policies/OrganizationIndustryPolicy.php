<?php

namespace AdvisingApp\Organization\Policies;

use AdvisingApp\Organization\Models\OrganizationIndustry;
use AdvisingApp\Prospect\Models\Prospect;
use App\Concerns\PerformsFeatureChecks;
use App\Enums\Feature;
use App\Models\Authenticatable;
use Illuminate\Auth\Access\Response;

class OrganizationIndustryPolicy
{
    use PerformsFeatureChecks;

    public function before(Authenticatable $authenticatable): ?Response
    {
        if (! is_null($response = $this->hasFeatures())) {
            return $response;
        }

        if (! $authenticatable->hasLicense(Prospect::getLicenseType())) {
            return Response::deny('You are not licensed for the Recruitment CRM.');
        }

        return null;
    }

    public function viewAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'settings.view-any',
            denyResponse: 'You do not have permission to view organization industries.'
        );
    }

    public function view(Authenticatable $authenticatable, OrganizationIndustry $organizationIndustry): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['settings.*.view'],
            denyResponse: 'You do not have permission to view this organization industry.'
        );
    }

    public function create(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'settings.create',
            denyResponse: 'You do not have permission to create organization industries.'
        );
    }

    public function update(Authenticatable $authenticatable, OrganizationIndustry $organizationIndustry): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['settings.*.update'],
            denyResponse: 'You do not have permission to update this organization industry.'
        );
    }

    public function delete(Authenticatable $authenticatable, OrganizationIndustry $organizationIndustry): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['settings.*.delete'],
            denyResponse: 'You do not have permission to delete this organization industry.'
        );
    }

    public function deleteAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['settings.*.delete'],
            denyResponse: 'You do not have permission to delete any organization industry.'
        );
    }

    public function restore(Authenticatable $authenticatable, OrganizationIndustry $organizationIndustry): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['settings.*.restore'],
            denyResponse: 'You do not have permission to restore this organization industry.'
        );
    }

    public function restoreAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['settings.*.restore'],
            denyResponse: 'You do not have permission to restore any organization industry.'
        );
    }

    public function forceDelete(Authenticatable $authenticatable, OrganizationIndustry $organizationIndustry): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['settings.*.force-delete'],
            denyResponse: 'You do not have permission to force delete this organization industry.'
        );
    }

    public function forceDeleteAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['settings.*.force-delete'],
            denyResponse: 'You do not have permission to force delete any organization industry.'
        );
    }

    /**
     * @return array<Feature>
     */
    protected function requiredFeatures(): array
    {
        return [Feature::OrganizationSupport];
    }
}
