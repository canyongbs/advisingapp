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

use AdvisingApp\Ai\Actions\AcceptAiConsentAgreement;
use AdvisingApp\Ai\Models\AiThreadFolder;
use AdvisingApp\Consent\Models\ConsentAgreement;
use App\Models\User;

it('records the user\'s consent and creates their default chat folders', function (): void {
    $user = User::factory()->create();
    $consentAgreement = ConsentAgreement::factory()->azureOpenAi()->create();

    expect($user->hasConsentedTo($consentAgreement))->toBeFalse()
        ->and($user->defaultAssistantChatFoldersHaveBeenCreated())->toBeFalse()
        ->and($user->aiThreadFolders()->count())->toBe(0);

    app(AcceptAiConsentAgreement::class)($user);

    expect($user->hasConsentedTo($consentAgreement))->toBeTrue()
        ->and($user->refresh()->defaultAssistantChatFoldersHaveBeenCreated())->toBeTrue()
        ->and($user->aiThreadFolders()->pluck('name')->all())->toEqualCanonicalizing(AiThreadFolder::defaults());
});

it('does not record consent or create the default chat folders twice', function (): void {
    $user = User::factory()->create();
    $consentAgreement = ConsentAgreement::factory()->azureOpenAi()->create();

    $firstUser = User::query()->findOrFail($user->getKey());
    $secondUser = User::query()->findOrFail($user->getKey());

    app(AcceptAiConsentAgreement::class)($firstUser);
    app(AcceptAiConsentAgreement::class)($secondUser);

    expect($consentAgreement->userConsentAgreements()->count())->toBe(1)
        ->and($user->aiThreadFolders()->count())->toBe(count(AiThreadFolder::defaults()));
});

it('does not create the default chat folders again when the user accepts an edited agreement', function (): void {
    $user = User::factory()->create();
    $consentAgreement = ConsentAgreement::factory()->azureOpenAi()->create();

    app(AcceptAiConsentAgreement::class)($user);
    $user->aiThreadFolders()->get()->each->delete();
    $consentAgreement->update(['body' => 'These are the new terms.']);

    expect($user->hasConsentedTo($consentAgreement))->toBeFalse();

    app(AcceptAiConsentAgreement::class)($user);

    expect($user->hasConsentedTo($consentAgreement))->toBeTrue()
        ->and($user->aiThreadFolders()->count())->toBe(0);
});
