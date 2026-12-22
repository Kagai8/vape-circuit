<?php

namespace App\Services\Payments;

use Carbon\CarbonInterface;

final readonly class PaymentResult
{
    public const STATUS_SUCCESSFUL = 'successful';

    public const STATUS_FAILED = 'failed';

    public const STATUS_PENDING = 'pending';

    /**
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $status,
        public string $reference,
        public int $amountMinor,
        public string $currency,
        public ?string $gatewayReference = null,
        public ?string $channel = null,
        public ?CarbonInterface $paidAt = null,
        public ?string $gatewayResponse = null,
        public array $metadata = [],
        public array $raw = [],
    ) {}

    public function isSuccessful(): bool
    {
        return $this->status === self::STATUS_SUCCESSFUL;
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }
}
