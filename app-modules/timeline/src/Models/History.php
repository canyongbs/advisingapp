<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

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

namespace AdvisingApp\Timeline\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @property array<string, mixed> $new
 * @property array<string, mixed> $old
 */
abstract class History extends Model
{
    use HasVersion4Uuids;
    use UsesTenantConnection;
    use SoftDeletes;

    protected $table = 'histories';

    protected $fillable = [
        'event',
        'old',
        'new',
    ];

    protected $casts = [
        'old' => 'array',
        'new' => 'array',
    ];

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return array<string, mixed>
     */
    public function getFormattedValueForKey(string $key): array
    {
        return [
            'key' => str($key)->headline()->toString(),
            'old' => $this->old[$key] ?? null,
            'new' => $this->new[$key],
        ];
    }

    /**
     * @return Collection<string, array<string, mixed>>
     */
    public function getFormattedValues(): Collection
    {
        return collect($this->new)
            ->keys()
            ->mapWithKeys(fn (string $key): array => [$key => $this->getFormattedValueForKey($key)]);
    }

    /**
     * @return Attribute<Collection<string, non-empty-array<string, mixed>>, never>
     */
    public function formatted(): Attribute
    {
        return Attribute::get(fn () => $this->getFormattedValues()->filter());
    }
}
