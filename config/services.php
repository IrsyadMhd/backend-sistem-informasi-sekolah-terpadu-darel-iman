<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'sipdei' => [
        'provider' => env('SIPDEI_PROVIDER', 'http'),
        'base_url' => rtrim(env('SIPDEI_BASE_URL', 'https://sipdei.dareliman.tech'), '/'),
        'api_key' => env('SIPDEI_API_KEY'),
        'webhook_secret' => env('SIPDEI_WEBHOOK_SECRET'),
        'cache_ttl' => (int) env('SIPDEI_CACHE_TTL', 600),
        'portal_sync_enabled' => (bool) env('SIPDEI_PORTAL_SYNC_ENABLED', true),
        'sync_delay_ms' => (int) env('SIPDEI_SYNC_DELAY_MS', 250),
        'sync_batch_limit' => (int) env('SIPDEI_SYNC_BATCH_LIMIT', 150),
        'sync_max_consecutive_rate_limits' => (int) env('SIPDEI_SYNC_MAX_429', 5),
        'simulation_fixture_path' => env('SIPDEI_SIMULATION_FIXTURE_PATH', storage_path('app/simulation/sipdei_billing_fixtures.json')),
        'simulation_seed_path' => database_path('seeders/fixtures/sipdei_billing_fixtures.json'),
    ],

    'koperasi' => [
        'api_key' => env('KOPERASI_API_KEY'),
    ],

];
