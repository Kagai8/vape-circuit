<?php

namespace App\Services\Delivery;

final readonly class DeliveryQuoteRequest
{
    public function __construct(
        public string $line1,
        public ?string $line2 = null,
        public ?string $area = null,
        public string $city = 'Nairobi',
        public ?string $postalCode = null,
        public ?float $latitude = null,
        public ?float $longitude = null,
    ) {}

    public function formatted(): string
    {
        return implode(', ', array_filter([
            trim($this->line1),
            $this->line2 !== null ? trim($this->line2) : null,
            $this->area !== null ? trim($this->area) : null,
            trim($this->city),
            'Kenya',
        ], fn (?string $part): bool => $part !== null && $part !== ''));
    }

    /**
     * @return array{line1: string, line2: string|null, area: string|null, city: string, postal_code: string|null}
     */
    public function toArray(): array
    {
        return [
            'line1' => trim($this->line1),
            'line2' => $this->line2 !== null && trim($this->line2) !== '' ? trim($this->line2) : null,
            'area' => $this->area !== null && trim($this->area) !== '' ? trim($this->area) : null,
            'city' => trim($this->city),
            'postal_code' => $this->postalCode !== null && trim($this->postalCode) !== '' ? trim($this->postalCode) : null,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
        ];
    }
}
