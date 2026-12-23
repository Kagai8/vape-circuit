<?php

namespace App\Services\Payments;

final readonly class PaymentRequest
{
    /**
     * @param  array<string, mixed>  $metadata
     * @param  list<string>|null  $channels
     */
    public function __construct(
        public string $reference,
        public float $amount,
        public string $currency,
        public string $email,
        public string $callbackUrl,
        public array $metadata = [],
        public ?string $customerName = null,
        public ?array $channels = null,
    ) {}
}
