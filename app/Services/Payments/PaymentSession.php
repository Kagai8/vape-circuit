<?php

namespace App\Services\Payments;

final readonly class PaymentSession
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $reference,
        public string $authorizationUrl,
        public ?string $accessCode = null,
        public array $raw = [],
    ) {}
}
