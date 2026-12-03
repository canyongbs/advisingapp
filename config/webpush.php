<?php

use App\Models\PushSubscription;

return [
    /**
     * These are the keys for authentication (VAPID).
     * These keys must be safely stored and should not change.
     */
    'vapid' => [
        'subject' => env('VAPID_SUBJECT'),
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'pem_file' => env('VAPID_PEM_FILE'),
    ],

    /**
     * This is the model that will be used for push subscriptions.
     */
    'model' => PushSubscription::class,

    /**
    * This is the app-owned table used by the configured PushSubscription model.
     */
    'table_name' => 'push_subscriptions',

    /**
    * This is the database connection used by the PushSubscription model.
     *
     * Push subscriptions belong to tenant `User` records, so they must live on
     * the per-tenant connection rather than the default (`landlord`) one.
     */
    'database_connection' => 'tenant',

    /**
     * The Guzzle client options used by Minishlink\WebPush.
     */
    'client_options' => [],

    /**
     * The automatic padding in bytes used by Minishlink\WebPush.
     * Set to false to support Firefox Android with v1 endpoint.
     */
    'automatic_padding' => env('WEBPUSH_AUTOMATIC_PADDING', true),
];
