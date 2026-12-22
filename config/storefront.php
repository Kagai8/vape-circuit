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

];
