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

namespace AdvisingApp\Form\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids as HasUuids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @property string $name
 * @property ?array<string, mixed> $content
 * @property bool $embed_enabled
 * @property bool $is_wizard
 * @property ?array<int, string> $allowed_domains
 * @property-read Collection<int, SubmissibleStep> $steps
 * @property-read Collection<int, SubmissibleField> $fields
 */
abstract class Submissible extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory;

    use HasUuids;
    use UsesTenantConnection;

    /**
     * @return HasMany<covariant SubmissibleField, $this>
     */
    abstract public function fields(): HasMany;

    /**
     * @return HasMany<covariant SubmissibleStep, $this>
     */
    abstract public function steps(): HasMany;

    /**
     * @return HasMany<covariant Submission, $this>
     */
    abstract public function submissions(): HasMany;

    /**
     * @return Attribute<string, string>
     */
    protected function name(): Attribute
    {
        return Attribute::make(get: fn ($value) => $this->hasCast('name') ? $this->castAttribute('name', $value) : $value);
    }

    /**
     * @return Attribute<array<array-key, mixed>|null, array<array-key, mixed>|null>
     */
    protected function content(): Attribute
    {
        return Attribute::make(get: fn ($value) => $this->hasCast('content') ? $this->castAttribute('content', $value) : $value);
    }

    /**
     * @return Attribute<bool, bool>
     */
    protected function embedEnabled(): Attribute
    {
        return Attribute::make(get: fn ($value) => $this->hasCast('embed_enabled') ? $this->castAttribute('embed_enabled', $value) : $value);
    }

    /**
     * @return Attribute<array<array-key, mixed>|null, array<array-key, mixed>|null>
     */
    protected function allowedDomains(): Attribute
    {
        return Attribute::make(get: fn ($value) => $this->hasCast('allowed_domains') ? $this->castAttribute('allowed_domains', $value) : $value);
    }

    /**
     * @return Attribute<bool, bool>
     */
    protected function isWizard(): Attribute
    {
        return Attribute::make(get: fn ($value) => $this->hasCast('is_wizard') ? $this->castAttribute('is_wizard', $value) : $value);
    }
}
