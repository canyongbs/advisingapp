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
import { createNode } from '@formkit/core';
import { forms } from '@formkit/inputs';
import { Window } from 'happy-dom';
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createPasswordStorageCoordinator } from '../src/FormKit/passwordStorage.js';

const window = new Window();
globalThis.Event = window.Event;
globalThis.HTMLFormElement = window.HTMLFormElement;

function createForm() {
    const root = window.document.createElement('div').attachShadow({ mode: 'open' });
    const form = window.document.createElement('form');
    form.id = 'form';
    root.append(form);

    const coordinator = createPasswordStorageCoordinator();
    let submissions = 0;
    const node = createNode({
        type: 'group',
        props: {
            id: 'form',
            __root: root,
            onSubmit: () => submissions++,
            onSubmitRaw: coordinator.prepareSubmit,
        },
        plugins: [
            (node) => {
                node.context = { handlers: {} };
                node.ledger.count('blocking', (message) => message.blocking);
                forms(node);
            },
        ],
    });

    form.addEventListener('submit', node.context.handlers.submit);

    return {
        coordinator,
        submissions: () => submissions,
        submit: () => form.dispatchEvent(new window.Event('submit', { cancelable: true })),
    };
}

const settle = () => new Promise((resolve) => setImmediate(resolve));

test('submits once after flushing a cleared optional password', async () => {
    const form = createForm();
    let dirty = true;
    form.coordinator.register('password', {
        needsFlush: () => dirty,
        flush: () => {
            dirty = false;
            return Promise.resolve(true);
        },
    });

    form.submit();
    await settle();

    assert.equal(form.submissions(), 1);
});

test('only retries once for repeated submits while a password save is pending', async () => {
    const form = createForm();
    let resolveFlush;
    let dirty = true;
    const flush = new Promise((resolve) => (resolveFlush = resolve));
    form.coordinator.register('password', {
        needsFlush: () => dirty,
        flush: () => flush,
    });

    form.submit();
    await settle();
    form.submit();
    await settle();
    assert.equal(form.submissions(), 0);

    dirty = false;
    resolveFlush(true);
    await settle();
    assert.equal(form.submissions(), 1);
});

test('does not submit after a failed password flush and permits a later retry', async () => {
    const form = createForm();
    let successful = false;
    let dirty = true;
    form.coordinator.register('password', {
        needsFlush: () => dirty,
        flush: () => {
            dirty = !successful;
            return Promise.resolve(successful);
        },
    });

    form.submit();
    await settle();
    assert.equal(form.submissions(), 0);

    successful = true;
    form.submit();
    await settle();
    assert.equal(form.submissions(), 1);
});
