<?php

namespace App\Services\Delivery;

use App\Support\Kes;
use Carbon\CarbonImmutable;

final readonly class DeliveryQuote
{
    public function __construct(
        public string $provider,
        public string $providerLabel,
        public string $quoteId,
        public float $fee,
        public string $currency,
        public int $etaMinMinutes,
        public int $etaMaxMinutes,
        public CarbonImmutable $expiresAt,
        public ?string $etaLabelOverride = null,
        public ?float $distanceKm = null,
    ) {}

    public function etaLabel(): string
    {
        if ($this->etaLabelOverride !== null && trim($this->etaLabelOverride) !== '') {
            return trim($this->etaLabelOverride);
        }

        if ($this->etaMinMinutes === $this->etaMaxMinutes) {
            return $this->etaMinMinutes.' min';
        }

        return $this->etaMinMinutes.'–'.$this->etaMaxMinutes.' min';
    }

    public function feeLabel(): string
    {
        return Kes::format($this->fee);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'provider_label' => $this->providerLabel,
            'quote_id' => $this->quoteId,
            'fee' => $this->fee,
            'fee_label' => $this->feeLabel(),
            'currency' => $this->currency,
            'eta_min' => $this->etaMinMinutes,
            'eta_max' => $this->etaMaxMinutes,
            'eta_label' => $this->etaLabel(),
            'expires_at' => $this->expiresAt->toIso8601String(),
            'distance_km' => $this->distanceKm !== null ? round($this->distanceKm, 1) : null,
        ];
    }
}
