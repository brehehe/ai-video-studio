<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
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

    'worker' => [
        'token' => env('WORKER_API_TOKEN'),
        'public_url' => rtrim((string) env('WORKER_PUBLIC_URL', env('APP_URL', '')), '/'),
        'provider_order' => array_values(array_filter(array_map('trim', explode(',', (string) env('WORKER_PROVIDER_ORDER', 'kaggle,hf_space,colab'))))),
        'colab_enabled' => filter_var(env('COLAB_WORKER_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'max_wait_seconds' => (int) env('WORKER_MAX_WAIT_SECONDS', 7200),
        'lease_seconds' => (int) env('WORKER_LEASE_SECONDS', 1800),
    ],

    'hf_space' => [
        'id' => env('HF_SPACE_ID', 'Totiyono832/Toti'),
        'token' => env('HF_TOKEN', ''),
    ],

];
