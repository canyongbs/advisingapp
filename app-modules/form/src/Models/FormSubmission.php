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

use AdvisingApp\Form\Enums\FormSubmissionRequestDeliveryMethod;
use AdvisingApp\Form\Enums\FormSubmissionStatus;
use AdvisingApp\Form\Observers\FormSubmissionObserver;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\StudentDataModel\Models\Scopes\LicensedToEducatable;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Models\User;
use CanyonGBS\Common\Models\Concerns\CanBeArchived;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property Student|Prospect|null $author
 *
 * @mixin IdeHelperFormSubmission
 */
#[ObservedBy([FormSubmissionObserver::class])]
class FormSubmission extends Submission
{
    use CanBeArchived;

    protected $fillable = [
        'canceled_at',
        'form_id',
        'request_method',
        'request_note',
        'submitted_at',
    ];

    protected $casts = [
        'submitted_at' => 'immutable_datetime',
        'canceled_at' => 'immutable_datetime',
        'request_method' => FormSubmissionRequestDeliveryMethod::class,
    ];

    /**
     * @return BelongsTo<Form, $this>
     */
    public function submissible(): BelongsTo
    {
        return $this
            ->belongsTo(Form::class, 'form_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    /**
     * @return BelongsToMany<FormField, $this, covariant FormFieldSubmission>
     */
    public function fields(): BelongsToMany
    {
        return $this->belongsToMany(
            FormField::class,
            'form_field_submission',
            'submission_id',
            'field_id',
        )
            ->withPivot(['id', 'response'])
            ->using(FormFieldSubmission::class);
    }

    public function deliverRequest(): void
    {
        $this->request_method->deliver($this);
    }

    /**
     * @param Builder<FormSubmission> $query
     *
     * @return Builder<FormSubmission>
     */
    public function scopeRequested(Builder $query): Builder
    {
        return $query->notSubmitted()->notCanceled();
    }

    /**
     * @param Builder<FormSubmission> $query
     *
     * @return Builder<FormSubmission>
     */
    public function scopeSubmitted(Builder $query): Builder
    {
        return $query->whereNotNull('submitted_at');
    }

    /**
     * @param Builder<FormSubmission> $query
     *
     * @return Builder<FormSubmission>
     */
    public function scopeCanceled(Builder $query): Builder
    {
        return $query->notSubmitted()->whereNotNull('canceled_at');
    }

    /**
     * @param Builder<FormSubmission> $query
     *
     * @return Builder<FormSubmission>
     */
    public function scopeNotSubmitted(Builder $query): Builder
    {
        return $query->whereNull('submitted_at');
    }

    /**
     * @param Builder<FormSubmission> $query
     *
     * @return Builder<FormSubmission>
     */
    public function scopeNotCanceled(Builder $query): Builder
    {
        return $query->whereNull('canceled_at');
    }

    public function getStatus(): FormSubmissionStatus
    {
        if ($this->submitted_at) {
            return FormSubmissionStatus::Submitted;
        }

        if ($this->canceled_at) {
            return FormSubmissionStatus::Canceled;
        }

        return FormSubmissionStatus::Requested;
    }

    protected static function booted(): void
    {
        static::addGlobalScope('licensed', function (Builder $builder): void {
            $builder->tap(new LicensedToEducatable('author'));
        });
    }
}
