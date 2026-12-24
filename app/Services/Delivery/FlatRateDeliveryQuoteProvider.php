<?php

namespace App\Services\Delivery;

use App\Services\Settings\StoreSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class FlatRateDeliveryQuoteProvider implements DeliveryQuoteProvider
{
    public function __construct(private readonly StoreSettings $settings) {}

    public function quote(DeliveryQuoteRequest $request): DeliveryQuote
    {
        $delivery = $this->settings->delivery();
        $ttl = max(1, (int) config('delivery.flat_rate.quote_ttl_minutes', 15));
        $pickup = $this->settings->pickupCoordinates();
        $distanceKm = DeliveryDistance::between(
            $pickup['latitude'],
            $pickup['longitude'],
            $request->latitude,
            $request->longitude,
        );
        $fee = (float) $delivery['flat_rate_fee'];

        if ($distanceKm !== null) {
            $fee += round($distanceKm * $delivery['flat_rate_per_km'], 2);
        }

        return new DeliveryQuote(
            provider: 'flat_rate',
            providerLabel: (string) config('delivery.providers.flat_rate', 'Local flat-rate estimate'),
            quoteId: 'flat_'.Str::lower(Str::random(20)),
            fee: round($fee, 2),
            currency: 'KES',
            etaMinMinutes: $delivery['flat_rate_eta_min'],
            etaMaxMinutes: $delivery['flat_rate_eta_max'],
            expiresAt: CarbonImmutable::now()->addMinutes($ttl),
            distanceKm: $distanceKm,
        );
    }
}
