<?php

namespace App\Services\Location;

use Illuminate\Support\Facades\Http;
use Throwable;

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

        $candidates = [
            ...$this->searchPhoton($query),
            ...$this->searchNominatim($query),
        ];

        $results = [];
        $seen = [];

        foreach ($candidates as $candidate) {
            $coordinateKey = 'c:'.round($candidate['latitude'], 4).','.round($candidate['longitude'], 4);
            $labelKey = 'l:'.mb_strtolower($candidate['line1'].'|'.$candidate['area'].'|'.$candidate['city']);

            if (isset($seen[$coordinateKey]) || isset($seen[$labelKey])) {
                continue;
            }

            $seen[$coordinateKey] = true;
            $seen[$labelKey] = true;
            $results[] = $candidate;

            if (count($results) >= 10) {
                break;
            }
        }

        return $results;
    }

    /**
     * @return list<array{label: string, line1: string, area: string, city: string, postal_code: string, latitude: float, longitude: float}>
     */
    private function searchPhoton(string $query): array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => (string) config('delivery.geocoding.user_agent'),
            ])
                ->acceptJson()
                ->timeout(max(1, (int) config('delivery.geocoding.timeout', 8)))
                ->get((string) config('delivery.geocoding.photon_url'), [
                    'q' => $query,
                    'lat' => (float) config('delivery.geocoding.nearby_lat', -1.286389),
                    'lon' => (float) config('delivery.geocoding.nearby_lon', 36.817223),
                    'limit' => 8,
                    'lang' => 'en',
                ]);
        } catch (Throwable) {
            return [];
        }

        $features = $response->json('features');

        if ($response->failed() || ! is_array($features)) {
            return [];
        }

        $allowed = $this->allowedCountries();
        $results = [];

        foreach ($features as $feature) {
            if (! is_array($feature)) {
                continue;
            }

            $properties = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
            $coordinates = $feature['geometry']['coordinates'] ?? null;

            if (! is_array($coordinates) || count($coordinates) < 2 || ! is_numeric($coordinates[0]) || ! is_numeric($coordinates[1])) {
                continue;
            }

            $country = strtolower(trim((string) ($properties['countrycode'] ?? '')));

            if ($allowed !== [] && ! in_array($country, $allowed, true)) {
                continue;
            }

            $name = trim((string) ($properties['name'] ?? ''));
            $street = trim((string) ($properties['street'] ?? ''));
            $house = trim((string) ($properties['housenumber'] ?? ''));
            $streetLine = trim($house.($house !== '' && $street !== '' ? ' ' : '').$street);
            $line1 = $this->composeLine1($name, $streetLine);

            if ($line1 === '') {
                $line1 = trim((string) ($properties['district'] ?? $properties['locality'] ?? $properties['city'] ?? ''));
            }

            if ($line1 === '') {
                continue;
            }

            $city = trim((string) ($properties['city'] ?? $properties['town'] ?? $properties['state'] ?? ''));
            $city = $city !== '' ? $city : 'Nairobi';
            $area = trim((string) ($properties['district'] ?? $properties['locality'] ?? $properties['county'] ?? ''));

            if ($area === '' || mb_strtolower($area) === mb_strtolower($city)) {
                $fallbackArea = trim((string) ($properties['locality'] ?? $properties['county'] ?? ''));
                $area = mb_strtolower($fallbackArea) !== mb_strtolower($city) ? $fallbackArea : '';
            }

            $labelParts = [];
            foreach ([$name, $streetLine, $area, $city, 'Kenya'] as $part) {
                $part = trim((string) $part);

                if ($part === '') {
                    continue;
                }

                $duplicate = false;
                foreach ($labelParts as $existing) {
                    if (mb_strtolower($existing) === mb_strtolower($part)) {
                        $duplicate = true;
                        break;
                    }
                }

                if (! $duplicate) {
                    $labelParts[] = $part;
                }
            }

            $results[] = [
                'label' => implode(', ', $labelParts),
                'line1' => $line1,
                'area' => $area,
                'city' => $city,
                'postal_code' => trim((string) ($properties['postcode'] ?? '')),
                'latitude' => (float) $coordinates[1],
                'longitude' => (float) $coordinates[0],
            ];
        }

        return $results;
    }

    /**
     * @return list<array{label: string, line1: string, area: string, city: string, postal_code: string, latitude: float, longitude: float}>
     */
    private function searchNominatim(string $query): array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => (string) config('delivery.geocoding.user_agent'),
            ])
                ->acceptJson()
                ->timeout(max(1, (int) config('delivery.geocoding.timeout', 8)))
                ->get((string) config('delivery.geocoding.search_url'), [
                    'format' => 'jsonv2',
                    'q' => $query,
                    'countrycodes' => (string) config('delivery.geocoding.country_codes', 'ke'),
                    'limit' => 8,
                    'addressdetails' => 1,
                ]);
        } catch (Throwable) {
            return [];
        }

        if ($response->failed() || ! is_array($response->json())) {
            return [];
        }

        $allowed = $this->allowedCountries();
        $results = [];

        foreach ($response->json() as $item) {
            if (! is_array($item) || ! isset($item['lat'], $item['lon'])) {
                continue;
            }

            $address = is_array($item['address'] ?? null) ? $item['address'] : [];
            $country = strtolower(trim((string) ($address['country_code'] ?? '')));

            if ($allowed !== [] && $country !== '' && ! in_array($country, $allowed, true)) {
                continue;
            }

            $parts = $this->partsFromAddress($address, (string) ($item['name'] ?? ''));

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
        try {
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
        } catch (Throwable) {
            return null;
        }

        if ($response->failed() || ! is_array($response->json()) || ! is_array($response->json('address'))) {
            return null;
        }

        $parts = $this->partsFromAddress($response->json('address'), (string) ($response->json('name') ?? ''));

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
     * @return list<string>
     */
    private function allowedCountries(): array
    {
        $raw = strtolower((string) config('delivery.geocoding.country_codes', 'ke'));

        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    private function composeLine1(string $name, string $streetLine): string
    {
        if ($name !== '' && $streetLine !== '' && mb_strtolower($name) !== mb_strtolower($streetLine)) {
            return $name.', '.$streetLine;
        }

        return $name !== '' ? $name : $streetLine;
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array{line1: string, area: string, city: string, postal_code: string}
     */
    private function partsFromAddress(array $address, string $name = ''): array
    {
        $road = trim((string) ($address['road'] ?? ''));
        $number = trim((string) ($address['house_number'] ?? ''));
        $street = trim($number.($number !== '' && $road !== '' ? ' ' : '').$road);
        $name = trim($name);

        if ($name !== '' && ! preg_match('/^[0-9]+$/', $name)) {
            $line1 = $this->composeLine1($name, $street);
        } else {
            $line1 = $street;
        }

        if ($line1 === '') {
            $line1 = trim((string) ($address['building'] ?? $address['neighbourhood'] ?? $address['suburb'] ?? $address['city_district'] ?? ''));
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
