<?php

$uberEnvironment = strtolower((string) env('UBER_DIRECT_ENVIRONMENT', 'sandbox'));
$uberProduction = $uberEnvironment === 'production';

return [

    /*
    |--------------------------------------------------------------------------
    | Delivery quote provider
    |--------------------------------------------------------------------------
    |
    | Default provider identifier. Admins can switch providers at runtime from
    | the settings screen; the value here is the fallback when no setting has
    | been saved yet. Supported: "flat_rate", "uber_direct".
    |
    */

    'provider' => env('DELIVERY_PROVIDER', 'flat_rate'),

    'providers' => [
        'flat_rate' => 'Local flat-rate estimate',
        'own_driver' => 'Own delivery riders',
        'uber_direct' => 'Uber Direct live quote',
    ],

    /*
    |--------------------------------------------------------------------------
    | Local flat-rate provider
    |--------------------------------------------------------------------------
    */

    'flat_rate' => [
        'fee' => (int) env('DELIVERY_FLAT_RATE_FEE', 300),
        'per_km' => (int) env('DELIVERY_FLAT_RATE_PER_KM', 50),
        'eta_min_minutes' => (int) env('DELIVERY_FLAT_RATE_ETA_MIN', 30),
        'eta_max_minutes' => (int) env('DELIVERY_FLAT_RATE_ETA_MAX', 60),
        'quote_ttl_minutes' => 15,
    ],

    /*
    |--------------------------------------------------------------------------
    | Store-owner delivery riders
    |--------------------------------------------------------------------------
    |
    | Flat fee and ETA used when the store fulfils deliveries with its own
    | drivers. Editable at runtime from admin settings.
    |
    */

    'own_driver' => [
        'fee' => (int) env('DELIVERY_OWN_DRIVER_FEE', 300),
        'per_km' => (int) env('DELIVERY_OWN_DRIVER_PER_KM', 50),
        'eta_min_minutes' => (int) env('DELIVERY_OWN_DRIVER_ETA_MIN', 20),
        'eta_max_minutes' => (int) env('DELIVERY_OWN_DRIVER_ETA_MAX', 45),
        'quote_ttl_minutes' => 15,
    ],

    /*
    |--------------------------------------------------------------------------
    | Uber Direct (quotes only)
    |--------------------------------------------------------------------------
    |
    | Credentials come from the environment and never reach the browser. Only
    | the Create Delivery Quote endpoint is used — no courier is booked.
    |
    */

    'uber_direct' => [
        'environment' => $uberProduction ? 'production' : 'sandbox',
        'client_id' => env('UBER_DIRECT_CLIENT_ID'),
        'client_secret' => env('UBER_DIRECT_CLIENT_SECRET'),
        'customer_id' => env('UBER_DIRECT_CUSTOMER_ID'),
        'scope' => env('UBER_DIRECT_SCOPE', 'eats.deliveries'),
        'api_base' => rtrim((string) env(
            'UBER_DIRECT_API_BASE',
            $uberProduction ? 'https://api.uber.com' : 'https://sandbox-api.uber.com',
        ), '/'),
        'auth_base' => rtrim((string) env(
            'UBER_DIRECT_AUTH_BASE',
            $uberProduction ? 'https://auth.uber.com' : 'https://sandbox-login.uber.com',
        ), '/'),
        'timeout' => (int) env('UBER_DIRECT_TIMEOUT', 8),
        'connect_timeout' => (int) env('UBER_DIRECT_CONNECT_TIMEOUT', 5),
        'token_expiry_buffer_seconds' => 300,
        'quote_ttl_minutes' => 15,
        'default_country' => env('UBER_DIRECT_COUNTRY', 'KE'),
        'default_postal_code' => env('UBER_DIRECT_DEFAULT_POSTAL_CODE', '00100'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Pickup defaults
    |--------------------------------------------------------------------------
    |
    | Editable at runtime from admin settings; these are only the fallbacks.
    |
    */

    'pickup' => [
        'name' => env('PICKUP_NAME', 'Vape Circuit'),
        'phone' => env('PICKUP_PHONE', '+254700000000'),
        'building' => env('PICKUP_BUILDING', ''),
        'address' => env('PICKUP_ADDRESS', 'Westlands Road, Westlands'),
        'area' => env('PICKUP_AREA', ''),
        'city' => env('PICKUP_CITY', 'Nairobi'),
        'latitude' => env('PICKUP_LATITUDE', -1.2670),
        'longitude' => env('PICKUP_LONGITUDE', 36.8065),
    ],

    'geocoding' => [
        'search_url' => env('GEOCODING_SEARCH_URL', 'https://nominatim.openstreetmap.org/search'),
        'photon_url' => env('GEOCODING_PHOTON_URL', 'https://photon.komoot.io/api'),
        'reverse_url' => env('GEOCODING_REVERSE_URL', 'https://nominatim.openstreetmap.org/reverse'),
        'country_codes' => env('GEOCODING_COUNTRY_CODES', 'ke'),
        'nearby_lat' => (float) env('GEOCODING_NEARBY_LAT', -1.286389),
        'nearby_lon' => (float) env('GEOCODING_NEARBY_LON', 36.817223),
        'timeout' => (int) env('GEOCODING_TIMEOUT', 8),
        'user_agent' => env('GEOCODING_USER_AGENT', 'VapeCircuit/1.0 (delivery address lookup)'),
    ],

    'maps' => [
        'tile_url' => env('MAPS_TILE_URL', 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'attribution' => env('MAPS_ATTRIBUTION', '&copy; OpenStreetMap contributors'),
    ],

];
