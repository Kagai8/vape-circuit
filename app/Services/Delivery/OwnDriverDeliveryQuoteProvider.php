<?php

namespace App\Services\Delivery;

use App\Services\Settings\StoreSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class OwnDriverDeliveryQuoteProvider implements DeliveryQuoteProvider
{
    public function __construct(private readonly StoreSettings $settings) {}

    public function quote(DeliveryQuoteRequest $request): DeliveryQuote
    {
        $delivery = $this->settings->delivery();
        $ttl = max(1, (int) config('delivery.own_driver.quote_ttl_minutes', 15));

        return new DeliveryQuote(
            provider: 'own_driver',
            providerLabel: (string) config('delivery.providers.own_driver', 'Own delivery riders'),
            quoteId: 'own_'.Str::lower(Str::random(20)),
            fee: (float) $delivery['own_driver_fee'],
            currency: 'KES',
            etaMinMinutes: $delivery['own_driver_eta_min'],
            etaMaxMinutes: $delivery['own_driver_eta_max'],
            expiresAt: CarbonImmutable::now()->addMinutes($ttl),
        );
    }
}
