<?php

namespace AdvisingApp\Organization\Models;

use AdvisingApp\Organization\Database\Factories\OrganizationTypeFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @mixin IdeHelperOrganizationType
 */
class OrganizationType extends Model
{
    /** @use HasFactory<OrganizationTypeFactory> */
    use HasFactory;

    use HasUuids;
    use UsesTenantConnection;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'is_default',
    ];

    protected $casts = [
        'is_default' => 'boolean',
    ];

    /**
     * @return HasMany<Organization, $this>
     */
    public function organizations(): HasMany
    {
        return $this->hasMany(Organization::class, 'type_id');
    }
}
