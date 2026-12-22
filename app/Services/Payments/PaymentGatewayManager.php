<?php

namespace App\Services\Payments;

use App\Services\Settings\StoreSettings;
use InvalidArgumentException;

class PaymentGatewayManager
{
    public function __construct(private readonly StoreSettings $settings) {}

    public function providerIdentifier(): string
    {
        return $this->settings->paymentProvider();
    }

    public function providerLabel(?string $identifier = null): string
    {
        return $this->settings->paymentProviderLabel($identifier);
    }

    public function available(): bool
    {
        return (bool) $this->settings->payments()['configured'];
    }

    /**
     * @throws InvalidArgumentException
     */
    public function for(string $identifier): PaymentGateway
    {
        return match ($identifier) {
            'fake' => app(FakePaymentGateway::class),
            'paystack' => app(PaystackGateway::class),
            default => throw new InvalidArgumentException("Unknown payment provider [{$identifier}]."),
        };
    }

    public function current(): PaymentGateway
    {
        return $this->for($this->providerIdentifier());
    }
}
