<?php

return [
    'paystack' => ['platform_key' => env('PAYSTACK_PLATFORM_SECRET_KEY'), 'platform_webhook_secret' => env('PAYSTACK_PLATFORM_WEBHOOK_SECRET'), 'min_amount' => (int) env('PAYSTACK_MIN_AMOUNT', 10000)],
    'meta' => ['app_secret' => env('META_APP_SECRET'), 'verify_token' => env('META_VERIFY_TOKEN'), 'version' => env('META_API_VERSION', 'v24.0'), 'platform_phone_number_id' => env('PLATFORM_WHATSAPP_PHONE_ID'), 'platform_token' => env('PLATFORM_WHATSAPP_TOKEN')],
    // Korapay Identity API (Nigerian CAC/KYB and BVN/KYC verification only;
    // customer and subscription payments stay on Paystack).
    'korapay' => [
        'secret_key' => env('KORAPAY_SECRET_KEY'),
        'base_url' => env('KORAPAY_BASE_URL', 'https://api.korapay.com/merchant/api/v1'),
    ],
    // Sendbox courier aggregator — used only to calculate delivery rates at
    // checkout (customer payments stay on Paystack). Tokens come from
    // developers.sendbox.co; point base_url at the staging host to sandbox-test.
    'sendbox' => [
        'secret_key' => env('SENDBOX_SECRET_KEY'),
        'base_url' => env('SENDBOX_BASE_URL', 'https://live.sendbox.co/shipping'),
    ],
    // Merchant advertising platform. Merchants prepay a fee (min ₦2500/week)
    // to run ads on other merchants' dashboards and (shopper opt-in) in
    // WhatsApp sessions. Shoppers earn a % of the ad fee as shipping credit
    // after viewing 20+ seconds and completing a paid session.
    'ads' => [
        'min_fee_kobo' => (int) env('ADS_MIN_FEE_KOBO', 250000),
        'default_duration_days' => (int) env('ADS_DEFAULT_DURATION_DAYS', 7),
        'default_reward_percent' => (int) env('ADS_DEFAULT_REWARD_PERCENT', 30),
        'required_dwell_seconds' => (int) env('ADS_REQUIRED_DWELL_SECONDS', 20),
    ],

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

    // Worker batch sizes per store:work run - keep small on shared hosting,
    // raise via env if the queues start backing up (see /admin/health).
    'worker' => [
        'queue_enabled' => env('WORKER_QUEUE_ENABLED', false),
        'queue' => env('WORKER_QUEUE', 'store-worker'),
        // Process webhook queues inline after the webhook ack (seconds instead
        // of waiting for the next cron tick). Disable if the host kills
        // post-response work: WORKER_INLINE=false.
        'inline' => env('WORKER_INLINE', true),
        'webhook_batch' => env('WORKER_WEBHOOK_BATCH', 2),
        'checkout_batch' => env('WORKER_CHECKOUT_BATCH', 2),
        'message_batch' => env('WORKER_MESSAGE_BATCH', 4),
        'cancellation_batch' => env('WORKER_CANCELLATION_BATCH', 5),
        // Unpaid pending orders older than this many hours are auto-cancelled
        // (stock released, coupon returned, customer notified).
        'cancel_after_hours' => env('WORKER_CANCEL_AFTER_HOURS', 25),
    ],

    // Merchant upload malware scanning: off | best_effort | strict.
    'malware' => [
        'mode' => env('UPLOAD_SCAN_MODE', 'best_effort'),
        'clamav_path' => env('CLAMSCAN_PATH', 'clamscan'),
        'command' => env('UPLOAD_SCAN_COMMAND'),
    ],

];
