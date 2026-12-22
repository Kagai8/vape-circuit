<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Payment provider
    |--------------------------------------------------------------------------
    |
    | Default provider identifier. Admins can switch providers at runtime from
    | the settings screen; the value here is the fallback when no setting has
    | been saved yet. Supported: "fake", "paystack".
    |
    */

    'provider' => env('PAYMENT_PROVIDER', 'fake'),

    'providers' => [
        'fake' => 'Fake gateway (local & test)',
        'paystack' => 'Paystack',
    ],

    /*
    |--------------------------------------------------------------------------
    | Paystack
    |--------------------------------------------------------------------------
    |
    | Credentials entered in admin settings take precedence over these env
    | fallbacks. The webhook signature is verified with the secret key.
    |
    */

    'paystack' => [
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'base_url' => rtrim((string) env('PAYSTACK_BASE_URL', 'https://api.paystack.co'), '/'),
        'timeout' => (int) env('PAYSTACK_TIMEOUT', 15),
        'connect_timeout' => (int) env('PAYSTACK_CONNECT_TIMEOUT', 5),
        'currency' => 'KES',
    ],

    /*
    |--------------------------------------------------------------------------
    | Fake gateway
    |--------------------------------------------------------------------------
    |
    | Used in tests and local development. No real money moves; a small hosted
    | page simulates the provider checkout so the redirect flow can be tested.
    |
    */

    'fake' => [
        'default_outcome' => env('PAYMENT_FAKE_OUTCOME', 'success'),
        'webhook_secret' => env('PAYMENT_FAKE_WEBHOOK_SECRET', 'vc-fake-webhook-secret'),
        'state_ttl_minutes' => 120,
    ],

];
