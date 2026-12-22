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

namespace AdvisingApp\Form\Actions;

use AdvisingApp\Form\Models\Secret;
use AdvisingApp\Form\Models\Submission;
use AdvisingApp\Form\Support\EncryptedSecretValue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

class AttachSubmissionSecret
{
    public function __invoke(Submission $submission, Model $fieldSubmission, string $secretId): void
    {
        $submission = $submission->newQuery()
            ->whereKey($submission->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        $secret = Secret::query()
            ->whereKey($secretId)
            ->whereNull('related_id')
            ->lockForUpdate()
            ->first();

        if (! $secret) {
            throw ValidationException::withMessages([
                'passwords' => 'One or more submitted passwords are no longer available.',
            ]);
        }

        if (blank($submission->secret_key)) {
            $submission->secret_key = Crypt::encryptString(
                'base64:' . base64_encode(Encrypter::generateKey(config('app.cipher')))
            );
            $submission->save();
        }

        $secret->value = EncryptedSecretValue::encrypt(
            Crypt::decryptString($secret->value),
            app(ResolveSubmissionSecretEncrypter::class)($submission),
        );
        $secret->related()->associate($fieldSubmission);
        $secret->save();
    }
}
