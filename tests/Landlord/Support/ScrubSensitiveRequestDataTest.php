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

use App\Support\ScrubSensitiveRequestData;
use Sentry\Event;

it('scrubs the password value from secret storage events', function (Event $event): void {
    foreach ([
        '/widgets/forms/store-secret',
        '/widgets/forms/store-secret/',
        '/widgets/forms/%73tore-secret',
        '/widgets/forms/store-secret%2F',
    ] as $path) {
        $event->setRequest([
            'url' => 'https://example.test' . $path,
            'data' => ['value' => 'hunter2', 'previous_secret_id' => 'abc'],
        ]);

        $scrubbed = ScrubSensitiveRequestData::handle($event);

        assert($scrubbed instanceof Event);

        expect($scrubbed->getRequest()['data'])->toBe(['value' => '[Filtered]', 'previous_secret_id' => 'abc']);
    }
})->with([
    'error' => fn (): Event => Event::createEvent(),
    'transaction' => fn (): Event => Event::createTransaction(),
]);

it('does not change unrelated events', function (): void {
    $event = Event::createEvent();
    $event->setRequest(['url' => 'https://example.test/forms', 'data' => ['value' => 'ordinary']]);

    $scrubbed = ScrubSensitiveRequestData::handle($event);

    assert($scrubbed instanceof Event);

    expect($scrubbed->getRequest()['data'])->toBe(['value' => 'ordinary']);
});

it('drops secret reveal events', function (): void {
    foreach ([
        '/submission-secrets/reveal',
        '/submission-secrets/reveal/',
        '/submission-secrets/%72eveal',
        '/submission-secrets/reveal%2F',
    ] as $path) {
        $event = Event::createEvent();
        $event->setRequest(['url' => 'https://example.test' . $path, 'data' => ['secret_id' => 'x']]);

        expect(ScrubSensitiveRequestData::handle($event))->toBeNull();
    }
});
