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

        return new DeliveryQuote(
            provider: 'flat_rate',
            providerLabel: (string) config('delivery.providers.flat_rate', 'Local flat-rate estimate'),
            quoteId: 'flat_'.Str::lower(Str::random(20)),
            fee: (float) $delivery['flat_rate_fee'],
            currency: 'KES',
            etaMinMinutes: $delivery['flat_rate_eta_min'],
            etaMaxMinutes: $delivery['flat_rate_eta_max'],
            expiresAt: CarbonImmutable::now()->addMinutes($ttl),
        );
    }
}
