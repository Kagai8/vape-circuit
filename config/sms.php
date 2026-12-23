<?php

return [

    /*
    |--------------------------------------------------------------------------
    | SMS provider
    |--------------------------------------------------------------------------
    |
    | Default provider identifier. Admins can switch providers at runtime from
    | the settings screen; the value here is the fallback when no setting has
    | been saved yet. Supported: "africastalking", "log".
    |
    */

    'provider' => env('SMS_PROVIDER', 'africastalking'),

    'providers' => [
        'africastalking' => "Africa's Talking",
        'log' => 'Log only (no SMS sent)',
    ],

    /*
    |--------------------------------------------------------------------------
    | Africa's Talking
    |--------------------------------------------------------------------------
    |
    | Credentials entered in admin settings take precedence over these env
    | fallbacks. Sandbox messages route to the Africa's Talking simulator and
    | always use the username "sandbox".
    |
    */

    'africastalking' => [
        'username' => env('AFRICASTALKING_USERNAME', 'sandbox'),
        'api_key' => env('AFRICASTALKING_API_KEY'),
        'environment' => env('AFRICASTALKING_ENVIRONMENT', 'sandbox'),
        'sender_id' => env('AFRICASTALKING_SENDER_ID'),
        'base_urls' => [
            'sandbox' => 'https://api.sandbox.africastalking.com/version1',
            'live' => 'https://api.africastalking.com/version1',
        ],
        'simulator_url' => 'https://simulator.africastalking.com:1517/',
        'timeout' => (int) env('AFRICASTALKING_TIMEOUT', 15),
        'connect_timeout' => (int) env('AFRICASTALKING_CONNECT_TIMEOUT', 5),
    ],

    'notifications' => [
        'order_placed' => (bool) env('SMS_NOTIFY_ORDER_PLACED', true),
        'order_status' => (bool) env('SMS_NOTIFY_ORDER_STATUS', true),
    ],

    'campaign_batch_size' => (int) env('SMS_CAMPAIGN_BATCH_SIZE', 20),

    // Rough per-SMS estimate shown in the admin composer (KES).
    'unit_cost_kes' => (float) env('SMS_UNIT_COST_KES', 0.8),

    'max_length' => 640,

];
