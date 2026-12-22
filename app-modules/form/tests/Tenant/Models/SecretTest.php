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

use AdvisingApp\Form\Models\Secret;
use AdvisingApp\Form\Support\EncryptedSecretValue;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;

it('stores encrypted values using the application and submission keys', function (): void {
    $password = 'example-password';
    $secret = new Secret();
    $secret->setAttribute('value', EncryptedSecretValue::encrypt($password));
    $secret->save();

    $stored = $secret->getConnection()->table($secret->getTable())->where('id', $secret->getKey())->value('value');

    expect($stored)->not->toBe($password)
        ->and(Crypt::decryptString($stored))->toBe($password)
        ->and($secret->refresh()->value)->toBe($stored);

    $encrypter = new Encrypter(Encrypter::generateKey(config('app.cipher')), config('app.cipher'));
    $secret->setAttribute('value', EncryptedSecretValue::encrypt($password, $encrypter));
    $secret->save();

    $stored = $secret->getConnection()->table($secret->getTable())->where('id', $secret->getKey())->value('value');

    expect($stored)->not->toBe($password)
        ->and($encrypter->decryptString($stored))->toBe($password)
        ->and($secret->refresh()->value)->toBe($stored);
});

it('rejects direct plaintext model writes', function (): void {
    $secret = new Secret();

    expect(fn () => $secret->setAttribute('value', 'example-password'))->toThrow(TypeError::class);
});

it('creates factory secrets encrypted at rest', function (): void {
    $secret = Secret::factory()->create();
    $stored = $secret->getConnection()->table($secret->getTable())->where('id', $secret->getKey())->value('value');

    expect(Crypt::decryptString($stored))->not->toBeEmpty()
        ->and($secret->refresh()->value)->toBe($stored);
});
