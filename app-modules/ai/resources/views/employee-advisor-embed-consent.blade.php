{{--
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
--}}
<x-layout>
    <main class="mx-auto flex max-w-5xl flex-col gap-6 p-6">
        <h1 class="text-left text-xl font-semibold text-gray-950 dark:text-white">
            {{ $consentAgreement->title }}
        </h1>

        <div class="prose max-w-none text-left dark:prose-invert">
            {{ str($consentAgreement->description)->markdown()->sanitizeHtml()->toHtmlString() }}
        </div>

        <x-filament::section>
            <div class="prose max-w-none text-left text-[.7rem] leading-4 dark:prose-invert">
                {{ str($consentAgreement->body)->markdown()->sanitizeHtml()->toHtmlString() }}
            </div>
        </x-filament::section>

        <form
            class="flex w-full flex-col gap-6"
            method="POST"
            action="{{ route('ai.employee-advisors.embed.consent', ['advisor' => $advisor]) }}"
        >
            @csrf

            <input name="origin" type="hidden" value="{{ $targetOrigin }}" />
            <input name="agreement_hash" type="hidden" value="{{ $consentAgreement->contentHash() }}" />

            <div>
                <label>
                    <x-filament::input.checkbox name="is_agreed" value="1" required />

                    <span class="ml-2 text-sm font-medium">I agree to the terms and conditions</span>
                </label>

                @error('is_agreed')
                    <p class="mt-2 text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex justify-start gap-3">
                <x-filament::button
                    :href="route('ai.employee-advisors.embed.authorize', ['advisor' => $advisor, 'origin' => $targetOrigin, 'has_declined' => true])"
                    tag="a"
                    outlined
                >
                    Cancel
                </x-filament::button>
                <x-filament::button type="submit">Continue</x-filament::button>
            </div>
        </form>
    </main>
</x-layout>
