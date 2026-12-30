<?php

return [
    // Set true to force every admin to set up an authenticator app (optional by default).
    'require_admin_2fa' => env('REQUIRE_ADMIN_2FA', false),

    // Shown on the public site and in the app's "About".
    'play_store_url' => env('PLAY_STORE_URL'),
    'app_store_url' => env('APP_STORE_URL'),

    // Video compression (Admin → Video library). Full paths if not on PATH.
    'ffmpeg' => env('FFMPEG_PATH', 'ffmpeg'),
    'ffprobe' => env('FFPROBE_PATH', 'ffprobe'),

    // Minimum app version the API supports; older apps are asked to update.
    'min_app_version' => env('MIN_APP_VERSION', '1.0.0'),

    // Proxies allowed to set X-Forwarded-For/Proto. Empty on plain cPanel; '*' or IPs behind Cloudflare/a load balancer.
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    // Features built but hidden in version 1. Server .env only, never the admin (App Store 2.3.1):
    // turn one on together with an app version that includes it, then `php artisan config:cache`.
    'features' => [
        'discussions' => env('FEATURE_DISCUSSIONS', false),
        'leaderboard' => env('FEATURE_LEADERBOARD', false),
        'lab_values' => env('FEATURE_LAB_VALUES', false),
        'search' => env('FEATURE_SEARCH', false),
        'referral_rewards' => env('FEATURE_REFERRAL_REWARDS', false),
        'widget' => env('FEATURE_WIDGET', true),
        'quick_actions' => env('FEATURE_QUICK_ACTIONS', false),
        'match' => env('FEATURE_MATCH', true),
    ],

    // Languages are managed in Admin → Languages (table `languages`); the list of
    // languages that may be added is in config/languages.php.
];
