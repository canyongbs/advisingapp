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
    import axios from 'axios';
    import DOMPurify from 'dompurify';
    import Echo from 'laravel-echo';
    import { marked } from 'marked';
    import Pusher from 'pusher-js/dist/web/pusher';
    import { nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
    import advisorDefaultAvatarUrl from '../../../resources/images/canyon-ai-headshot.jpg?url';
    import loadingSpinner from '../../customer-advisor/public/images/loading-spinner.svg?url';
    import userAvatar from '../../customer-advisor/public/images/user-default-avatar.svg?url';

    const props = defineProps({
        entryUrl: {
            type: String,
            required: true,
        },
    });

    // The widget's own HTTP client, so that it never changes the defaults of a client on the host page.
    const http = axios.create({
        withCredentials: true,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });

    const config = ref(null);
    const loadingError = ref(null);
    const isSignedIn = ref(false);
    const isSigningIn = ref(false);
    const signInError = ref(null);
    const hasSessionEnded = ref(false);
    const threadId = ref(null);
    const isStartingThread = ref(false);
    const messages = ref([]);
    const message = ref('');
    const currentResponse = ref('');
    const isLoading = ref(false);
    const responseError = ref(null);
    const isRateLimited = ref(false);
    const isChannelReady = ref(false);
    const channelError = ref(null);
    const messagesContainer = ref(null);

    let accessToken = null;
    let signedInUserId = null;
    let refreshPromise = null;
    let echo = null;
    let lastUserMessage = null;
    let wasLastUserMessageAccepted = false;
    let rateLimitRetryTimer = null;
    let responseTimeout = null;
    let signInPopupWatcher = null;
    let stopWaitingToRetry = null;

    class SessionEndedError extends Error {}

    // Someone else signed in while the request was in flight, so the chat was cleared and the request dropped.
    class SignedInUserChangedError extends Error {}

    function renderMarkdown(raw) {
        return DOMPurify.sanitize(marked.parse(raw), {
            ADD_TAGS: ['a'],
            ADD_ATTR: ['href', 'title', 'class', 'src', 'alt'],
        });
    }

    function scrollToLatestMessage() {
        nextTick(() => {
            if (messagesContainer.value) {
                messagesContainer.value.scrollTop = messagesContainer.value.scrollHeight;
            }
        });
    }

    function signedIn(token, userId) {
        // Someone else signed in after the session ended, so they must not see the previous user's chat.
        if (signedInUserId !== null && userId !== signedInUserId) {
            resetChat();
        }

        signedInUserId = userId;
        accessToken = token;
        isSignedIn.value = true;
        hasSessionEnded.value = false;
        signInError.value = null;

        // The channel could not be authorized while the session was over.
        if (threadId.value && !isChannelReady.value) {
            subscribeToThread();
        }
    }

    function resetChat() {
        if (threadId.value) {
            echo?.leave(`advisor-thread-${threadId.value}`);
        }

        clearTimeout(rateLimitRetryTimer);
        clearTimeout(responseTimeout);
        stopWaitingToRetry?.();

        threadId.value = null;
        messages.value = [];
        message.value = '';
        currentResponse.value = '';
        responseError.value = null;
        isRateLimited.value = false;
        isLoading.value = false;
        isChannelReady.value = false;
        channelError.value = null;
        lastUserMessage = null;
        wasLastUserMessageAccepted = false;
    }

    function endSession() {
        clearTimeout(responseTimeout);

        accessToken = null;
        isSignedIn.value = false;
        hasSessionEnded.value = true;
        isLoading.value = false;
    }

    // Requests that fail with a 401 while a refresh is already running wait for that refresh, since a
    // refresh token can only be used once. The identity is checked here, once, so that no waiting
    // request is sent again as a different user.
    function refreshAccessToken() {
        refreshPromise ??= http
            .post(config.value.refresh_url)
            .then((response) => {
                if (response.data.user_id !== signedInUserId) {
                    signedIn(response.data.access_token, response.data.user_id);

                    return 'user-changed';
                }

                accessToken = response.data.access_token;

                return 'refreshed';
            })
            .catch(() => 'failed')
            .finally(() => {
                refreshPromise = null;
            });

        return refreshPromise;
    }

    // Each request belongs to the user who sent it, so it is dropped if someone else has signed in since.
    async function authorizedPost(url, data = {}) {
        const requestUserId = signedInUserId;

        const ensureUserIsUnchanged = () => {
            if (signedInUserId !== requestUserId) {
                throw new SignedInUserChangedError();
            }
        };

        const send = async () => {
            const response = await http.post(url, data, { headers: { Authorization: `Bearer ${accessToken}` } });

            ensureUserIsUnchanged();

            return response;
        };

        try {
            return await send();
        } catch (error) {
            if (error.response?.status !== 401) {
                throw error;
            }

            ensureUserIsUnchanged();

            const refreshResult = await refreshAccessToken();

            if (refreshResult === 'failed') {
                endSession();

                throw new SessionEndedError();
            }

            if (refreshResult === 'user-changed') {
                throw new SignedInUserChangedError();
            }

            ensureUserIsUnchanged();

            return await send();
        }
    }

    onMounted(async () => {
        window.addEventListener('message', handleSignInMessage);

        try {
            const response = await http.post(props.entryUrl);

            config.value = response.data;

            if (response.data.access_token) {
                signedIn(response.data.access_token, response.data.user_id);
            }
        } catch (error) {
            loadingError.value = error.response?.data?.error ?? 'An error occurred while loading the advisor.';
        }
    });

    onUnmounted(() => {
        window.removeEventListener('message', handleSignInMessage);
        clearInterval(signInPopupWatcher);
        clearTimeout(rateLimitRetryTimer);
        clearTimeout(responseTimeout);
        stopWaitingToRetry?.();
        echo?.disconnect();
    });

    function signIn() {
        signInError.value = null;

        // The pop-up must open straight from the click, or the browser blocks it.
        const popup = window.open(
            `${config.value.authorize_url}?origin=${encodeURIComponent(window.location.origin)}`,
            'advising-app-employee-advisor-sign-in',
            'width=500,height=650',
        );

        if (!popup) {
            signInError.value = 'Your browser blocked the sign-in window. Allow pop-ups for this site, then try again.';

            return;
        }

        isSigningIn.value = true;

        clearInterval(signInPopupWatcher);

        signInPopupWatcher = setInterval(() => {
            if (popup.closed) {
                clearInterval(signInPopupWatcher);

                // Give the pop-up's message a moment to arrive before giving up on it.
                setTimeout(() => {
                    if (!isSignedIn.value) {
                        isSigningIn.value = false;
                    }
                }, 1000);
            }
        }, 500);
    }

    async function handleSignInMessage(event) {
        if (!config.value || event.origin !== new URL(config.value.authorize_url).origin) {
            return;
        }

        if (event.data?.type !== 'advising-app-employee-advisor-authorization') {
            return;
        }

        if (event.data.error) {
            signInError.value = event.data.error;
            isSigningIn.value = false;

            return;
        }

        try {
            const response = await http.post(config.value.sign_in_url, { sign_in_code: event.data.sign_in_code });

            signedIn(response.data.access_token, response.data.user_id);
        } catch {
            signInError.value = 'We could not sign you in. Please try again.';
        } finally {
            isSigningIn.value = false;
        }
    }

    function connectToWebsockets() {
        if (echo) {
            return;
        }

        const websocketsConfig = config.value.websockets_config;

        echo = new Echo({
            ...websocketsConfig,
            Pusher,
            authorizer: (channel) => ({
                authorize: (socketId, callback) => {
                    authorizedPost(websocketsConfig.authEndpoint, {
                        socket_id: socketId,
                        channel_name: channel.name,
                    })
                        .then((response) => callback(null, response.data))
                        .catch((error) => callback(error, null));
                },
            }),
        });

        // Pusher subscribes the channel again once it reconnects, which makes it ready again.
        echo.connector.pusher.connection.bind('state_change', ({ current }) => {
            if (current !== 'connected') {
                isChannelReady.value = false;
            }
        });
    }

    // Messages can only be sent once the channel is subscribed, or the start of the reply could be missed.
    function subscribeToThread() {
        connectToWebsockets();

        const subscribedThreadId = threadId.value;
        const channelName = `advisor-thread-${subscribedThreadId}`;

        // A channel whose authorization failed is not subscribed again unless it is left first.
        echo.leave(channelName);

        isChannelReady.value = false;
        channelError.value = null;

        echo.private(channelName)
            .subscribed(() => {
                if (threadId.value === subscribedThreadId) {
                    isChannelReady.value = true;
                }
            })
            .error(() => {
                if (threadId.value !== subscribedThreadId) {
                    return;
                }

                isChannelReady.value = false;

                // When the session has ended, the channel is subscribed again once the user signs in.
                if (isSignedIn.value) {
                    channelError.value = 'We could not connect to the advisor.';
                }
            })
            .listen('.advisor-message.chunk', (data) => {
                startResponseTimeout();

                currentResponse.value += data.content;
                scrollToLatestMessage();
            })
            .listen('.advisor-message.finished', handleResponseFinished);
    }

    // A reply whose events were missed, such as while the connection dropped, would otherwise wait
    // forever. This matches the in-app advisor.
    function startResponseTimeout() {
        clearTimeout(responseTimeout);

        responseTimeout = setTimeout(
            () => {
                responseError.value = 'An error happened when sending your message.';
                isRateLimited.value = false;
                currentResponse.value = '';
                isLoading.value = false;
            },
            10 * 60 * 1000,
        );
    }

    async function startChat() {
        isStartingThread.value = true;

        try {
            const response = await authorizedPost(config.value.start_thread_url);

            threadId.value = response.data.thread_id;

            subscribeToThread();
        } catch (error) {
            if (!(error instanceof SessionEndedError || error instanceof SignedInUserChangedError)) {
                loadingError.value = 'An error occurred while starting the chat.';
            }
        } finally {
            isStartingThread.value = false;
        }
    }

    function handleResponseFinished(data) {
        clearTimeout(responseTimeout);

        // Heavy traffic: wait for the rate limit to reset, then retry, as the in-app advisor does.
        if (data.rate_limit_resets_after_seconds) {
            responseError.value = 'Heavy traffic, just a few more moments...';
            isRateLimited.value = true;
            currentResponse.value = '';

            rateLimitRetryTimer = setTimeout(() => retryMessage(), data.rate_limit_resets_after_seconds * 1000);

            return;
        }

        if (data.error) {
            responseError.value = data.error;
            isRateLimited.value = false;
            currentResponse.value = '';
            isLoading.value = false;

            return;
        }

        if (currentResponse.value) {
            messages.value.push({ from: 'advisor', content: renderMarkdown(currentResponse.value) });
        }

        responseError.value = null;
        isRateLimited.value = false;
        currentResponse.value = '';
        isLoading.value = false;
        scrollToLatestMessage();
    }

    async function postMessage(url, content) {
        clearTimeout(rateLimitRetryTimer);

        responseError.value = null;
        isRateLimited.value = false;
        isLoading.value = true;
        currentResponse.value = '';

        startResponseTimeout();

        try {
            await authorizedPost(url, { thread_id: threadId.value, content });

            wasLastUserMessageAccepted = true;
        } catch (error) {
            if (error instanceof SignedInUserChangedError) {
                return;
            }

            if (error instanceof SessionEndedError) {
                // Shown once the user signs in again, so that they can send the message again.
                responseError.value = 'Your message was not sent because your session ended.';

                return;
            }

            clearTimeout(responseTimeout);

            responseError.value = error.response?.data?.message ?? 'An error happened when sending your message.';
            isLoading.value = false;
        }
    }

    function sendMessage() {
        const content = message.value.trim();

        if (!content || isLoading.value || !isChannelReady.value) {
            return;
        }

        message.value = '';
        lastUserMessage = content;
        wasLastUserMessageAccepted = false;
        messages.value.push({ from: 'user', content });
        scrollToLatestMessage();

        postMessage(config.value.send_message_url, content);
    }

    // A message the server never accepted is sent again, since only sending it saves the thread.
    function retryMessage() {
        if (!lastUserMessage) {
            return;
        }

        stopWaitingToRetry?.();
        stopWaitingToRetry = null;

        // Retrying while the channel is not subscribed could miss the reply, so wait until it is.
        if (!(isSignedIn.value && isChannelReady.value)) {
            stopWaitingToRetry = watch(
                () => isSignedIn.value && isChannelReady.value,
                (canRetry) => {
                    if (canRetry) {
                        retryMessage();
                    }
                },
            );

            return;
        }

        postMessage(
            wasLastUserMessageAccepted ? config.value.retry_message_url : config.value.send_message_url,
            lastUserMessage,
        );
    }

    function handleMessageKeydown(event) {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            sendMessage();
        }
    }
</script>

<template>
    <div class="flex h-full min-h-96 flex-col rounded bg-white text-gray-900 ring-1 ring-gray-300/50">
        <div v-if="loadingError" class="m-auto p-8 text-center text-red-600">
            <p>Error loading the advisor: {{ loadingError }}</p>
        </div>

        <div v-else-if="!config" class="m-auto p-8">
            <img class="h-8 w-8 animate-spin" :src="loadingSpinner" alt="Loading..." />
        </div>

        <template v-else>
            <div class="flex items-center gap-3 border-b border-gray-200 px-4 py-3">
                <img
                    class="h-10 w-10 rounded-full object-cover"
                    :src="config.advisor.avatar_url || advisorDefaultAvatarUrl"
                    :alt="config.advisor.name"
                />
                <div class="min-w-0">
                    <h1 class="truncate font-semibold">{{ config.advisor.name }}</h1>
                    <p v-if="!threadId" class="text-sm text-gray-600">{{ config.advisor.description }}</p>
                </div>
            </div>

            <div v-if="!isSignedIn" class="m-auto flex max-w-sm flex-col items-center gap-3 p-8 text-center">
                <p class="text-sm text-gray-700">
                    {{
                        hasSessionEnded
                            ? 'Your session has ended. Sign in again to continue.'
                            : 'Sign in with your Advising App account to chat with this advisor.'
                    }}
                </p>
                <button
                    class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700 disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="isSigningIn"
                    @click="signIn"
                >
                    {{ isSigningIn ? 'Signing in...' : 'Sign in' }}
                </button>
                <p v-if="signInError" class="text-sm text-red-600">{{ signInError }}</p>
            </div>

            <div v-else-if="!threadId" class="m-auto p-8">
                <button
                    class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700 disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="isStartingThread"
                    @click="startChat"
                >
                    {{ isStartingThread ? 'Starting...' : 'Start New Chat' }}
                </button>
            </div>

            <template v-if="threadId && isSignedIn">
                <div ref="messagesContainer" class="flex-1 divide-y divide-gray-100 overflow-y-auto">
                    <div v-for="(chatMessage, index) in messages" :key="index" class="flex items-start gap-3 px-4 py-3">
                        <img
                            class="h-8 w-8 shrink-0 rounded-full object-cover"
                            :src="
                                chatMessage.from === 'advisor'
                                    ? config.advisor.avatar_url || advisorDefaultAvatarUrl
                                    : userAvatar
                            "
                            :alt="chatMessage.from === 'advisor' ? config.advisor.name : 'You'"
                        />
                        <div
                            v-if="chatMessage.from === 'advisor'"
                            class="prose prose-sm max-w-none"
                            v-html="chatMessage.content"
                        ></div>
                        <div v-else class="prose prose-sm max-w-none whitespace-pre-wrap">
                            {{ chatMessage.content }}
                        </div>
                    </div>

                    <div v-if="isLoading" class="flex items-start gap-3 px-4 py-3">
                        <img
                            class="h-8 w-8 shrink-0 rounded-full object-cover"
                            :src="config.advisor.avatar_url || advisorDefaultAvatarUrl"
                            :alt="config.advisor.name"
                        />
                        <div
                            v-if="currentResponse"
                            class="prose prose-sm max-w-none"
                            v-html="renderMarkdown(currentResponse)"
                        ></div>
                        <span v-else class="text-sm italic text-gray-400">Thinking...</span>
                    </div>
                </div>

                <div
                    v-if="responseError"
                    class="mx-4 mb-2 flex items-center justify-between gap-3 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"
                >
                    <span>{{ responseError }}</span>
                    <button
                        v-if="!isRateLimited"
                        class="shrink-0 font-semibold underline disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="!isChannelReady"
                        @click="retryMessage"
                    >
                        Try again
                    </button>
                </div>

                <div
                    v-if="channelError"
                    class="mx-4 mb-2 flex items-center justify-between gap-3 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"
                >
                    <span>{{ channelError }}</span>
                    <button class="shrink-0 font-semibold underline" @click="subscribeToThread">Try again</button>
                </div>

                <div class="border-t border-gray-200 p-3">
                    <label class="sr-only" for="employee-advisor-message">Message</label>
                    <textarea
                        id="employee-advisor-message"
                        v-model="message"
                        class="w-full resize-none rounded-md border border-gray-300 p-2 text-sm focus:border-gray-500 focus:outline-none"
                        rows="3"
                        :placeholder="isChannelReady ? 'Ask your question...' : 'Connecting...'"
                        :disabled="isLoading || !isChannelReady"
                        @keydown="handleMessageKeydown"
                    ></textarea>
                    <div class="mt-2 flex justify-end">
                        <button
                            class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700 disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="isLoading || !isChannelReady || !message.trim()"
                            @click="sendMessage"
                        >
                            Send
                        </button>
                    </div>
                </div>
            </template>
        </template>
    </div>
</template>
