<?php

/*
<COPYRIGHT>

    Copyright © 2016-2027, Canyon GBS Inc. All rights reserved.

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

namespace AdvisingApp\Consent\Models;

use AdvisingApp\Audit\Models\Concerns\Auditable as AuditableTrait;
use AdvisingApp\Consent\Database\Factories\ConsentAgreementFactory;
use AdvisingApp\Consent\Enums\ConsentAgreementType;
use AdvisingApp\Consent\Observers\ConsentAgreementObserver;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @mixin IdeHelperConsentAgreement
 */
#[ObservedBy([ConsentAgreementObserver::class])]
class ConsentAgreement extends Model implements Auditable
{
    /** @use HasFactory<ConsentAgreementFactory> */
    use HasFactory;

    use HasVersion4Uuids;
    use UsesTenantConnection;
    use AuditableTrait;

    protected $casts = [
        'type' => ConsentAgreementType::class,
    ];

    protected $fillable = [
        'title',
        'description',
        'body',
    ];

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        /** @phpstan-ignore argument.templateType (We are using some Laravel magic here to use Tenant as a Pivot without actually being a pivot) */
        return $this->belongsToMany(User::class, 'user_consent_agreements')
            ->using(UserConsentAgreement::class) // @phpstan-ignore argument.type (Same as above)
            ->withPivot('ip_address', 'deleted_at')
            ->withTimestamps();
    }

    /**
     * @return HasMany<UserConsentAgreement, $this>
     */
    public function userConsentAgreements(): HasMany
    {
        return $this->hasMany(UserConsentAgreement::class, 'consent_agreement_id');
    }

    public function contentHash(): string
    {
        return hash('sha256', json_encode([$this->title, $this->description, $this->body], JSON_THROW_ON_ERROR));
    }
}
