<?php

namespace AdvisingApp\Organization\Policies;

use AdvisingApp\Organization\Models\OrganizationType;
use AdvisingApp\Prospect\Models\Prospect;
use App\Concerns\PerformsFeatureChecks;
use App\Enums\Feature;
use App\Models\Authenticatable;
use Illuminate\Auth\Access\Response;

class OrganizationTypePolicy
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
            denyResponse: 'You do not have permission to view organization types.'
        );
    }

    public function view(Authenticatable $authenticatable, OrganizationType $organizationType): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['settings.*.view'],
            denyResponse: 'You do not have permission to view this organization type.'
        );
    }

    public function create(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'settings.create',
            denyResponse: 'You do not have permission to create organization types.'
        );
    }

    public function update(Authenticatable $authenticatable, OrganizationType $organizationType): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['settings.*.update'],
            denyResponse: 'You do not have permission to update this organization type.'
        );
    }

    public function delete(Authenticatable $authenticatable, OrganizationType $organizationType): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['settings.*.delete'],
            denyResponse: 'You do not have permission to delete this organization type.'
        );
    }

    public function deleteAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['settings.*.delete'],
            denyResponse: 'You do not have permission to delete any organization type.'
        );
    }

    public function restore(Authenticatable $authenticatable, OrganizationType $organizationType): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['settings.*.restore'],
            denyResponse: 'You do not have permission to restore this organization type.'
        );
    }

    public function restoreAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['settings.*.restore'],
            denyResponse: 'You do not have permission to restore any organization type.'
        );
    }

    public function forceDelete(Authenticatable $authenticatable, OrganizationType $organizationType): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['settings.*.force-delete'],
            denyResponse: 'You do not have permission to force delete this organization type.'
        );
    }

    public function forceDeleteAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: ['settings.*.force-delete'],
            denyResponse: 'You do not have permission to force delete any organization type.'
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
