<?php

return [
    'paystack' => ['platform_key' => env('PAYSTACK_PLATFORM_SECRET_KEY'), 'platform_webhook_secret' => env('PAYSTACK_PLATFORM_WEBHOOK_SECRET')],
    'meta' => ['app_secret' => env('META_APP_SECRET'), 'verify_token' => env('META_VERIFY_TOKEN'), 'version' => env('META_API_VERSION', 'v24.0'), 'platform_phone_number_id' => env('PLATFORM_WHATSAPP_PHONE_ID'), 'platform_token' => env('PLATFORM_WHATSAPP_TOKEN'), 'carousel_template' => env('META_CAROUSEL_TEMPLATE'), 'carousel_language' => env('META_CAROUSEL_LANGUAGE', 'en_US'), 'carousel_cards' => env('META_CAROUSEL_CARDS', 3)],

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

];
