<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'web_push' => [
        'vapid_subject' => env('WEB_PUSH_VAPID_SUBJECT'),
        'vapid_public_key' => env('WEB_PUSH_VAPID_PUBLIC_KEY'),
        'vapid_private_key' => env('WEB_PUSH_VAPID_PRIVATE_KEY'),
    ],

    'composio' => [
        'api_key' => env('COMPOSIO_API_KEY'),
        'base_url' => env('COMPOSIO_BASE_URL', 'https://backend.composio.dev'),
        'connected_account_id' => env('COMPOSIO_CONNECTED_ACCOUNT_ID'),
        'auth_config_id' => env('COMPOSIO_AUTH_CONFIG_ID'),
        'user_id' => env('COMPOSIO_USER_ID'),
        'tool_version' => env('COMPOSIO_TOOL_VERSION', '20260915_00'),
        'timeout' => (int) env('COMPOSIO_TIMEOUT', 120),
    ],

];
