<?php

namespace App\Services\Location;

use Illuminate\Support\Facades\Http;

class LocationService
{
    /**
     * @return list<array{label: string, line1: string, area: string, city: string, postal_code: string, latitude: float, longitude: float}>
     */
    public function search(string $query): array
    {
        $query = trim($query);

        if (mb_strlen($query) < 3) {
            return [];
        }

        $response = Http::withHeaders([
            'User-Agent' => (string) config('delivery.geocoding.user_agent'),
        ])
            ->acceptJson()
            ->timeout(max(1, (int) config('delivery.geocoding.timeout', 8)))
            ->get((string) config('delivery.geocoding.search_url'), [
                'format' => 'jsonv2',
                'q' => $query,
                'countrycodes' => (string) config('delivery.geocoding.country_codes', 'ke'),
                'limit' => 6,
                'addressdetails' => 1,
            ]);

        if ($response->failed() || ! is_array($response->json())) {
            return [];
        }

        $results = [];

        foreach ($response->json() as $item) {
            if (! is_array($item) || ! isset($item['lat'], $item['lon'])) {
                continue;
            }

            $parts = $this->partsFromAddress(is_array($item['address'] ?? null) ? $item['address'] : []);

            $results[] = [
                'label' => (string) ($item['display_name'] ?? $parts['line1']),
                'line1' => $parts['line1'],
                'area' => $parts['area'],
                'city' => $parts['city'],
                'postal_code' => $parts['postal_code'],
                'latitude' => (float) $item['lat'],
                'longitude' => (float) $item['lon'],
            ];
        }

        return $results;
    }

    /**
     * @return array{label: string, line1: string, area: string, city: string, postal_code: string, latitude: float, longitude: float}|null
     */
    public function reverse(float $latitude, float $longitude): ?array
    {
        $response = Http::withHeaders([
            'User-Agent' => (string) config('delivery.geocoding.user_agent'),
        ])
            ->acceptJson()
            ->timeout(max(1, (int) config('delivery.geocoding.timeout', 8)))
            ->get((string) config('delivery.geocoding.reverse_url'), [
                'format' => 'jsonv2',
                'lat' => $latitude,
                'lon' => $longitude,
                'addressdetails' => 1,
            ]);

        if ($response->failed() || ! is_array($response->json()) || ! is_array($response->json('address'))) {
            return null;
        }

        $parts = $this->partsFromAddress($response->json('address'));

        return [
            'label' => (string) ($response->json('display_name') ?? $parts['line1']),
            'line1' => $parts['line1'],
            'area' => $parts['area'],
            'city' => $parts['city'],
            'postal_code' => $parts['postal_code'],
            'latitude' => $latitude,
            'longitude' => $longitude,
        ];
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array{line1: string, area: string, city: string, postal_code: string}
     */
    private function partsFromAddress(array $address): array
    {
        $road = trim((string) ($address['road'] ?? ''));
        $number = trim((string) ($address['house_number'] ?? ''));
        $line1 = trim($number.($number !== '' && $road !== '' ? ' ' : '').$road);

        if ($line1 === '') {
            $line1 = trim((string) ($address['neighbourhood'] ?? $address['suburb'] ?? $address['city_district'] ?? ''));
        }

        $area = trim((string) ($address['suburb'] ?? $address['neighbourhood'] ?? $address['city_district'] ?? $address['county'] ?? ''));
        $city = trim((string) ($address['city'] ?? $address['town'] ?? $address['village'] ?? $address['municipality'] ?? $address['state'] ?? ''));

        return [
            'line1' => $line1,
            'area' => $area,
            'city' => $city !== '' ? $city : 'Nairobi',
            'postal_code' => trim((string) ($address['postcode'] ?? '')),
        ];
    }
}
