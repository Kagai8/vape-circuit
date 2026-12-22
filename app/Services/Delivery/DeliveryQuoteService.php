<?php

namespace App\Services\Delivery;

use App\Services\Settings\StoreSettings;

class DeliveryQuoteService
{
    public function __construct(private readonly StoreSettings $settings) {}

    public function providerIdentifier(): string
    {
        return $this->settings->delivery()['provider'];
    }

    public function providerLabel(): string
    {
        $providers = (array) config('delivery.providers', []);

        return (string) ($providers[$this->providerIdentifier()] ?? $this->providerIdentifier());
    }

    public function provider(): DeliveryQuoteProvider
    {
        return match ($this->providerIdentifier()) {
            'uber_direct' => app(UberDirectDeliveryQuoteProvider::class),
            default => app(FlatRateDeliveryQuoteProvider::class),
        };
    }

    /**
     * @throws DeliveryQuoteException
     */
    public function quote(DeliveryQuoteRequest $request): DeliveryQuote
    {
        return $this->provider()->quote($request);
    }
}
