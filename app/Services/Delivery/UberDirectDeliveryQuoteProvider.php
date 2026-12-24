<?php

namespace App\Services\Delivery;

use App\Services\Settings\StoreSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class UberDirectDeliveryQuoteProvider implements DeliveryQuoteProvider
{
    public function __construct(private readonly StoreSettings $settings) {}

    public function quote(DeliveryQuoteRequest $request): DeliveryQuote
    {
        $config = $this->config();
        $this->ensureConfigured($config);

        $token = $this->token($config);
        $url = $config['api_base'].'/v1/customers/'.rawurlencode((string) $config['customer_id']).'/delivery_quotes';
        $pickupParts = $this->pickupParts();
        $dropoffParts = $request->toArray();

        $payload = [
            'pickup_address' => $this->addressJson($pickupParts, $config),
            'dropoff_address' => $this->addressJson($dropoffParts, $config),
        ];

        if (is_numeric($pickupParts['latitude'] ?? null) && is_numeric($pickupParts['longitude'] ?? null)) {
            $payload['pickup_latitude'] = (float) $pickupParts['latitude'];
            $payload['pickup_longitude'] = (float) $pickupParts['longitude'];
        }

        if (is_numeric($dropoffParts['latitude'] ?? null) && is_numeric($dropoffParts['longitude'] ?? null)) {
            $payload['dropoff_latitude'] = (float) $dropoffParts['latitude'];
            $payload['dropoff_longitude'] = (float) $dropoffParts['longitude'];
        }

        $response = $this->sendQuoteRequest($config, $url, $payload, $token);

        if ($response->status() === 401) {
            $this->forgetToken($config);
            $response = $this->sendQuoteRequest($config, $url, $payload, $this->token($config));
        }

        if (! $response->successful()) {
            Log::warning('Uber Direct delivery quote failed.', [
                'status' => $response->status(),
                'body' => Str::limit($response->body(), 300),
            ]);

            throw DeliveryQuoteException::unavailable();
        }

        $data = $response->json();

        if (! is_array($data) || ! isset($data['id'], $data['fee']) || ! is_string($data['id']) || ! is_numeric($data['fee'])) {
            Log::warning('Uber Direct delivery quote returned an unexpected payload.');

            throw DeliveryQuoteException::unavailable();
        }

        $eta = $this->etaFromResponse($data);

        if ($eta === null) {
            $delivery = $this->settings->delivery();
            $eta = [$delivery['flat_rate_eta_min'], $delivery['flat_rate_eta_max']];
        }

        $expiresAt = $this->expiresAtFromResponse($data, $config);

        return new DeliveryQuote(
            provider: 'uber_direct',
            providerLabel: (string) config('delivery.providers.uber_direct', 'Uber Direct live quote'),
            quoteId: $data['id'],
            fee: round(((float) $data['fee']) / 100, 2),
            currency: strtoupper((string) ($data['currency'] ?? 'KES')),
            etaMinMinutes: $eta[0],
            etaMaxMinutes: $eta[1],
            expiresAt: $expiresAt,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        return $this->settings->uberDirectConfig();
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function ensureConfigured(array $config): void
    {
        if (
            blank($config['client_id'] ?? null)
            || blank($config['client_secret'] ?? null)
            || blank($config['customer_id'] ?? null)
        ) {
            throw DeliveryQuoteException::unavailable();
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function token(array $config): string
    {
        $cacheKey = $this->tokenCacheKey($config);
        $cached = Cache::get($cacheKey);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->timeout($this->timeout($config))
                ->connectTimeout($this->connectTimeout($config))
                ->post($config['auth_base'].'/oauth/v2/token', [
                    'client_id' => $config['client_id'],
                    'client_secret' => $config['client_secret'],
                    'grant_type' => 'client_credentials',
                    'scope' => $config['scope'] ?? 'eats.deliveries',
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('Uber Direct token request failed.', ['error' => $exception->getMessage()]);

            throw DeliveryQuoteException::unavailable();
        }

        if (! $response->successful()) {
            Log::warning('Uber Direct token request rejected.', ['status' => $response->status()]);

            throw DeliveryQuoteException::unavailable();
        }

        $data = $response->json();
        $token = is_array($data) ? ($data['access_token'] ?? null) : null;

        if (! is_string($token) || $token === '') {
            Log::warning('Uber Direct token response was missing an access token.');

            throw DeliveryQuoteException::unavailable();
        }

        $expiresIn = (int) ($data['expires_in'] ?? 0);
        $buffer = (int) ($config['token_expiry_buffer_seconds'] ?? 300);
        $ttl = $expiresIn > 0 ? max(1, $expiresIn - $buffer) : 300;

        Cache::put($cacheKey, $token, now()->addSeconds($ttl));

        return $token;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function forgetToken(array $config): void
    {
        Cache::forget($this->tokenCacheKey($config));
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function tokenCacheKey(array $config): string
    {
        return 'delivery.uber_direct.token.'.sha1(implode('|', [
            (string) ($config['auth_base'] ?? ''),
            (string) ($config['client_id'] ?? ''),
            (string) ($config['scope'] ?? ''),
        ]));
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, string>  $payload
     */
    private function sendQuoteRequest(array $config, string $url, array $payload, string $token): Response
    {
        try {
            return Http::withToken($token)
                ->acceptJson()
                ->asJson()
                ->timeout($this->timeout($config))
                ->connectTimeout($this->connectTimeout($config))
                ->post($url, $payload);
        } catch (ConnectionException $exception) {
            Log::warning('Uber Direct delivery quote request failed.', ['error' => $exception->getMessage()]);

            throw DeliveryQuoteException::unavailable();
        }
    }

    /**
     * @return array{line1: string, line2: string|null, area: string|null, city: string, postal_code: string|null}
     */
    private function pickupParts(): array
    {
        $pickup = $this->settings->pickup();

        return [
            'line1' => trim(($pickup['building'] !== '' ? $pickup['building'].', ' : '').$pickup['address']),
            'line2' => null,
            'area' => $pickup['area'] !== '' ? $pickup['area'] : null,
            'city' => $pickup['city'],
            'postal_code' => null,
            'latitude' => $this->settings->pickupLatitude(),
            'longitude' => $this->settings->pickupLongitude(),
        ];
    }

    /**
     * @param  array<string, mixed>  $parts
     * @param  array<string, mixed>  $config
     */
    private function addressJson(array $parts, array $config): string
    {
        $street = array_values(array_filter([
            $parts['line1'] ?? null,
            $parts['line2'] ?? null,
        ], fn (mixed $line): bool => is_string($line) && trim($line) !== ''));

        $city = trim((string) ($parts['city'] ?? ''));
        $area = trim((string) ($parts['area'] ?? ''));
        $postal = trim((string) ($parts['postal_code'] ?? ''));

        if ($postal === '' && strtolower($city) === 'nairobi') {
            $postal = (string) ($config['default_postal_code'] ?? '00100');
        }

        return (string) json_encode([
            'street_address' => $street !== [] ? array_map('trim', $street) : [$city],
            'state' => $area !== '' ? $area : $city,
            'city' => $city,
            'zip_code' => $postal,
            'country' => (string) ($config['default_country'] ?? 'KE'),
        ], JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: int, 1: int}|null
     */
    private function etaFromResponse(array $data): ?array
    {
        $dropoffEta = $data['dropoff_eta'] ?? null;

        if (is_string($dropoffEta) && $dropoffEta !== '') {
            try {
                $eta = CarbonImmutable::parse($dropoffEta);
                $minutes = (int) ceil(CarbonImmutable::now()->diffInSeconds($eta, false) / 60);

                if ($minutes >= 1) {
                    $min = max(1, (int) floor($minutes * 0.75));

                    return [$min, max($min, $minutes)];
                }
            } catch (Throwable) {
                // Fall through to duration parsing.
            }
        }

        $duration = $data['duration'] ?? null;

        if (is_numeric($duration) && (int) $duration > 0) {
            $minutes = max(1, (int) round(((int) $duration) / 60));

            return [max(1, (int) floor($minutes * 0.8)), max(1, (int) ceil($minutes * 1.2))];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $config
     */
    private function expiresAtFromResponse(array $data, array $config): CarbonImmutable
    {
        $expiresAt = $data['expires_at'] ?? null;

        if (is_string($expiresAt) && $expiresAt !== '') {
            try {
                $parsed = CarbonImmutable::parse($expiresAt);

                if ($parsed->isFuture()) {
                    return $parsed;
                }
            } catch (Throwable) {
                // Fall through to the default TTL.
            }
        }

        return CarbonImmutable::now()->addMinutes(max(1, (int) ($config['quote_ttl_minutes'] ?? 15)));
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function timeout(array $config): int
    {
        return max(1, (int) ($config['timeout'] ?? 8));
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function connectTimeout(array $config): int
    {
        return max(1, (int) ($config['connect_timeout'] ?? 5));
    }
}
