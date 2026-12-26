<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Domains
    |--------------------------------------------------------------------------
    |
    | Every teacher gets "<slug>.<base_domain>". The central site (sign-up,
    | Super Admin) lives on "<central_subdomain>.<base_domain>". No domain is
    | hard-coded anywhere else in the app.
    |
    */

    'base_domain' => env('APP_BASE_DOMAIN', 'nexoralms.localhost'),

    'central_subdomain' => env('APP_CENTRAL_SUBDOMAIN', 'app'),

    'scheme' => env('APP_SCHEME', 'http'),

    'reserved_slugs' => [
        'app', 'www', 'api', 'admin', 'mail', 'static', 'assets', 'cdn',
        'help', 'support', 'status', 'billing', 'manage', 'dashboard', 'nexora',
    ],

    /*
    |--------------------------------------------------------------------------
    | Time
    |--------------------------------------------------------------------------
    |
    | The database stores UTC (config/app.php timezone). Everything shown to
    | people, and every "which month is it" decision, uses this timezone.
    |
    */

    'display_timezone' => 'Asia/Colombo',

    /*
    |--------------------------------------------------------------------------
    | Trial
    |--------------------------------------------------------------------------
    */

    'trial_days' => 30,

    /*
    |--------------------------------------------------------------------------
    | SMS and one-time codes
    |--------------------------------------------------------------------------
    |
    | sms.driver: "log" writes messages to storage/logs/laravel.log (no SMS
    | provider yet). A provider is added later as another SmsSender.
    |
    */

    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
    ],

    'otp' => [
        'length' => 6,
        'minutes' => 5,          // a code works for 5 minutes
        'max_attempts' => 5,     // wrong tries before a new code is needed
        'resend_seconds' => 60,  // one code per minute per mobile / email
        'daily_limit' => 10,     // codes per mobile / email per day
    ],

    /*
    |--------------------------------------------------------------------------
    | Zoom (Server-to-Server OAuth)
    |--------------------------------------------------------------------------
    |
    | Each site keeps its own Zoom keys (Settings -> Zoom, stored encrypted).
    | The ZOOM_* keys below are used only when APP_ENV=local and the site has
    | none, so a developer can test with their own Zoom account.
    |
    */

    'zoom' => [
        'days_ahead' => 14, // meetings are made this many days before the class
        'local_fallback' => [
            'account_id' => env('ZOOM_ACCOUNT_ID'),
            'client_id' => env('ZOOM_CLIENT_ID'),
            'client_secret' => env('ZOOM_CLIENT_SECRET'),
            'webhook_secret' => env('ZOOM_WEBHOOK_SECRET'),
        ],
    ],

];
