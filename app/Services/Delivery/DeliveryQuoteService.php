<?php

namespace App\Services\Delivery;

use App\Services\Settings\StoreSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class DeliveryQuoteService
{
    public function __construct(private readonly StoreSettings $settings) {}

    public function providerIdentifier(): string
    {
        $provider = $this->settings->delivery()['provider'];

        if ($provider === 'uber_direct' && ! $this->settings->uberLiveQuotesEnabled()) {
            return 'flat_rate';
        }

        return $provider;
    }

    public function providerLabel(?string $identifier = null): string
    {
        $identifier ??= $this->providerIdentifier();
        $providers = (array) config('delivery.providers', []);

        return (string) ($providers[$identifier] ?? $identifier);
    }

    public function provider(): DeliveryQuoteProvider
    {
        return match ($this->providerIdentifier()) {
            'uber_direct' => app(UberDirectDeliveryQuoteProvider::class),
            'own_driver' => app(OwnDriverDeliveryQuoteProvider::class),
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

    public function pickupQuote(): DeliveryQuote
    {
        $ttl = max(1, (int) config('delivery.pickup.quote_ttl_minutes', 30));

        return new DeliveryQuote(
            provider: 'pickup',
            providerLabel: 'Pickup from store',
            quoteId: 'pickup_'.Str::lower(Str::random(20)),
            fee: 0.0,
            currency: 'KES',
            etaMinMinutes: 0,
            etaMaxMinutes: 0,
            expiresAt: CarbonImmutable::now()->addMinutes($ttl),
            etaLabelOverride: 'Ready for collection',
        );
    }
}
