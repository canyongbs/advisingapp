<!--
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
-->
<script setup>
    import { createMessage } from '@formkit/core';
    import axios from 'axios';
    import { inject, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
    import { passwordStorageKey } from '../passwordStorage.js';

    const props = defineProps({
        context: Object,
    });

    const passwordInput = ref(null);
    const typedValue = ref('');
    const storedSecretId = ref(props.context.node.value ?? null);
    const isEditing = ref(storedSecretId.value === null);
    const isDirty = ref(false);
    const isRemovalPending = ref(false);
    const isStoring = ref(false);
    const storagePromise = ref(null);
    const passwordStorage = inject(passwordStorageKey, null);
    let unregister = null;

    onMounted(() => {
        unregister = passwordStorage?.register(props.context.id, {
            flush: storeSecret,
            needsFlush: () => storagePromise.value !== null || isDirty.value,
        });
    });

    onBeforeUnmount(() => unregister?.());

    function editSecret() {
        typedValue.value = '';
        isDirty.value = false;
        isEditing.value = true;
        nextTick(() => passwordInput.value?.focus());
    }

    function removeSecret() {
        typedValue.value = '';
        isDirty.value = true;
        isRemovalPending.value = true;
        isEditing.value = true;

        return storeSecret(true);
    }

    function storeSecret(shouldRemove = false) {
        if (shouldRemove) {
            isRemovalPending.value = true;
        }

        const shouldRemoveSecret = isRemovalPending.value;

        props.context.node.store.remove('secret-storage-failed');

        if (storagePromise.value) {
            return storagePromise.value;
        }

        if (!isDirty.value) {
            isEditing.value = storedSecretId.value === null;

            return Promise.resolve(true);
        }

        if (!shouldRemoveSecret && typedValue.value === '') {
            isDirty.value = false;
            isEditing.value = storedSecretId.value === null;

            return Promise.resolve(true);
        }

        isStoring.value = true;
        props.context.node.store.set(
            createMessage({
                blocking: true,
                key: 'storing-secret',
                value: 'Saving password securely.',
                visible: false,
            }),
        );

        storagePromise.value = (async () => {
            try {
                const { data } = await axios.post(props.context.storeUrl, {
                    value: shouldRemoveSecret ? null : typedValue.value,
                    previous_secret_id: storedSecretId.value,
                });

                typedValue.value = '';
                storedSecretId.value = data.id;
                isEditing.value = data.id === null;
                isDirty.value = false;
                isRemovalPending.value = false;
                await props.context.node.input(data.id);

                return true;
            } catch {
                props.context.node.store.set(
                    createMessage({
                        blocking: true,
                        key: 'secret-storage-failed',
                        value: 'The password could not be saved. Please try again.',
                    }),
                );

                return false;
            } finally {
                isStoring.value = false;
                storagePromise.value = null;
                props.context.node.store.remove('storing-secret');
            }
        })();

        return storagePromise.value;
    }

    function handleInput() {
        isDirty.value = true;
        isRemovalPending.value = false;
    }
</script>

<template>
    <div v-if="storedSecretId !== null && !isEditing" class="flex w-full items-center gap-3 px-3 py-2">
        <span class="text-gray-500">••••••••</span>
        <template v-if="!context.disabled">
            <button type="button" class="text-sm font-medium text-brand-600" @click="editSecret">Edit</button>
            <button type="button" class="text-sm font-medium text-red-600" @click="removeSecret">Remove</button>
        </template>
    </div>

    <input
        v-else
        ref="passwordInput"
        v-model="typedValue"
        type="password"
        autocomplete="new-password"
        :id="context.id"
        :name="context.node.name"
        :disabled="isStoring || context.disabled"
        :class="context.classes.input"
        @input="handleInput"
        @blur="storeSecret()"
    />
</template>
