<?php

namespace App\Services\Payments;

use Carbon\CarbonInterface;

final readonly class PaymentWebhook
{
    public const STATUS_SUCCESSFUL = 'successful';

    public const STATUS_FAILED = 'failed';

    public const STATUS_PENDING = 'pending';

    public const STATUS_IGNORED = 'ignored';

    /**
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $eventId,
        public string $type,
        public string $status,
        public ?string $reference = null,
        public ?int $amountMinor = null,
        public ?string $currency = null,
        public ?string $gatewayReference = null,
        public ?string $channel = null,
        public ?CarbonInterface $paidAt = null,
        public ?string $gatewayResponse = null,
        public array $metadata = [],
        public array $raw = [],
    ) {}

    public function isIgnored(): bool
    {
        return $this->status === self::STATUS_IGNORED;
    }

    public function toResult(): PaymentResult
    {
        return new PaymentResult(
            status: $this->status,
            reference: (string) $this->reference,
            amountMinor: (int) $this->amountMinor,
            currency: (string) $this->currency,
            gatewayReference: $this->gatewayReference,
            channel: $this->channel,
            paidAt: $this->paidAt,
            gatewayResponse: $this->gatewayResponse,
            metadata: $this->metadata,
            raw: $this->raw,
        );
    }
}
