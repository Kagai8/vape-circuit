<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Storefront contact details
    |--------------------------------------------------------------------------
    |
    | Shared with every Inertia page (header, footer, home and shop) so the
    | contact details can be updated from .env without touching the UI.
    |
    */

    'contact' => [
        'email' => env('STOREFRONT_CONTACT_EMAIL', 'hello@vapecircuit.co.ke'),
        'location' => env('STOREFRONT_CONTACT_LOCATION', 'Westlands, Nairobi'),
        'hours' => env('STOREFRONT_CONTACT_HOURS', 'Mon–Sat · 9am–6pm'),
        'whatsapp' => env('STOREFRONT_CONTACT_WHATSAPP') ?: null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Cart
    |--------------------------------------------------------------------------
    */

    'cart' => [
        'max_quantity_per_line' => (int) env('STOREFRONT_CART_MAX_QUANTITY', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Checkout
    |--------------------------------------------------------------------------
    */

    'checkout' => [
        // How long stock stays reserved while an order awaits payment.
        'reservation_minutes' => (int) env('CHECKOUT_RESERVATION_MINUTES', 30),
        // Lifetime of the signed confirmation link emailed to guests.
        'guest_link_days' => (int) env('CHECKOUT_GUEST_LINK_DAYS', 30),
    ],

];
