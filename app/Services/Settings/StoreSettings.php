<?php

namespace App\Services\Settings;

use App\Models\Setting;
use App\Services\Content\ContentCache;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class StoreSettings
{
    /**
     * @var array<string, mixed>|null
     */
    private ?array $values = null;

    /**
     * @return array<string, mixed>
     */
    private function values(): array
    {
        if ($this->values === null) {
            $this->values = Setting::query()
                ->get(['key', 'value'])
                ->mapWithKeys(fn (Setting $setting): array => [$setting->key => $setting->value])
                ->all();
        }

        return $this->values;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $values = $this->values();

        if (! array_key_exists($key, $values) || $values[$key] === null) {
            return $default;
        }

        return $values[$key];
    }

    public function set(string $key, mixed $value): void
    {
        if ($value === null || $value === '') {
            Setting::query()->where('key', $key)->delete();
        } else {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }

        if ($this->values === null) {
            $this->values = [];
        }

        $this->values[$key] = $value;
        ContentCache::flush();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            $this->set($key, $value);
        }
    }

    public function forget(string $key): void
    {
        Setting::query()->where('key', $key)->delete();

        if ($this->values !== null) {
            unset($this->values[$key]);
        }

        ContentCache::flush();
    }

    /**
     * Store a secret encrypted at rest. Empty values remove the stored secret.
     */
    public function setSecret(string $key, ?string $plain): void
    {
        if ($plain === null || trim($plain) === '') {
            $this->forget($key);

            return;
        }

        $this->set($key, ['encrypted' => Crypt::encryptString(trim($plain))]);
    }

    public function getSecret(string $key): ?string
    {
        $value = $this->values()[$key] ?? null;

        if (is_array($value) && isset($value['encrypted']) && is_string($value['encrypted'])) {
            try {
                return Crypt::decryptString($value['encrypted']);
            } catch (Throwable) {
                return null;
            }
        }

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function hasStoredSecret(string $key): bool
    {
        $value = $this->values()[$key] ?? null;

        return is_array($value) && isset($value['encrypted']) && is_string($value['encrypted']);
    }

    /**
     * @return array{provider: string, flat_rate_fee: int, flat_rate_per_km: int, flat_rate_eta_min: int, flat_rate_eta_max: int, own_driver_fee: int, own_driver_per_km: int, own_driver_eta_min: int, own_driver_eta_max: int}
     */
    public function delivery(): array
    {
        $provider = (string) $this->get('delivery.provider', config('delivery.provider', 'flat_rate'));

        if (! array_key_exists($provider, (array) config('delivery.providers', []))) {
            $provider = 'flat_rate';
        }

        $etaMin = max(1, (int) $this->get('delivery.flat_rate.eta_min', config('delivery.flat_rate.eta_min_minutes', 30)));
        $etaMax = max($etaMin, (int) $this->get('delivery.flat_rate.eta_max', config('delivery.flat_rate.eta_max_minutes', 60)));
        $ownEtaMin = max(1, (int) $this->get('delivery.own_driver.eta_min', config('delivery.own_driver.eta_min_minutes', 20)));
        $ownEtaMax = max($ownEtaMin, (int) $this->get('delivery.own_driver.eta_max', config('delivery.own_driver.eta_max_minutes', 45)));

        return [
            'provider' => $provider,
            'flat_rate_fee' => max(0, (int) $this->get('delivery.flat_rate.fee', config('delivery.flat_rate.fee', 300))),
            'flat_rate_per_km' => max(0, (int) $this->get('delivery.flat_rate.per_km', config('delivery.flat_rate.per_km', 50))),
            'flat_rate_eta_min' => $etaMin,
            'flat_rate_eta_max' => $etaMax,
            'own_driver_fee' => max(0, (int) $this->get('delivery.own_driver.fee', config('delivery.own_driver.fee', 300))),
            'own_driver_per_km' => max(0, (int) $this->get('delivery.own_driver.per_km', config('delivery.own_driver.per_km', 50))),
            'own_driver_eta_min' => $ownEtaMin,
            'own_driver_eta_max' => $ownEtaMax,
        ];
    }

    /**
     * @return array{name: string, phone: string, building: string, address: string, area: string, city: string}
     */
    public function pickup(): array
    {
        $defaults = (array) config('delivery.pickup', []);

        return [
            'name' => trim((string) $this->get('pickup.name', $defaults['name'] ?? 'Vape Circuit')),
            'phone' => trim((string) $this->get('pickup.phone', $defaults['phone'] ?? '')),
            'building' => trim((string) $this->get('pickup.building', $defaults['building'] ?? '')),
            'address' => trim((string) $this->get('pickup.address', $defaults['address'] ?? '')),
            'area' => trim((string) $this->get('pickup.area', $defaults['area'] ?? '')),
            'city' => trim((string) $this->get('pickup.city', $defaults['city'] ?? 'Nairobi')),
        ];
    }

    public function pickupFormattedAddress(): string
    {
        $pickup = $this->pickup();
        $parts = array_values(array_filter([
            $pickup['building'],
            $pickup['address'],
            $pickup['area'],
            $pickup['city'],
        ], static fn (string $part): bool => $part !== ''));

        $unique = [];

        foreach ($parts as $part) {
            $needle = mb_strtolower($part);

            foreach ($unique as $kept) {
                if (str_contains(mb_strtolower($kept), $needle)) {
                    continue 2;
                }
            }

            $unique[] = $part;
        }

        return implode(', ', $unique);
    }

    /**
     * @return array{email: string, location: string, hours: string, whatsapp: string|null}
     */
    public function contact(): array
    {
        $defaults = (array) config('storefront.contact', []);
        $whatsapp = $this->get('contact.whatsapp', $defaults['whatsapp'] ?? null);

        return [
            'email' => (string) $this->get('contact.email', $defaults['email'] ?? ''),
            'location' => (string) $this->get('contact.location', $defaults['location'] ?? ''),
            'hours' => (string) $this->get('contact.hours', $defaults['hours'] ?? ''),
            'whatsapp' => is_string($whatsapp) && trim($whatsapp) !== '' ? trim($whatsapp) : null,
        ];
    }

    /**
     * @return array{provider: string, configured: bool, paystack: array{configured: bool, mode: string, public_key: string, public_key_set: bool, secret_key_set: bool, secret_key_hint: string|null, secret_source: string|null, public_source: string|null}}
     */
    public function payments(): array
    {
        $provider = $this->paymentProvider();
        $paystack = $this->paystackStatus();

        return [
            'provider' => $provider,
            'configured' => $provider === 'fake'
                || ($provider === 'paystack' && $paystack['configured']),
            'paystack' => $paystack,
        ];
    }

    public function paymentProvider(): string
    {
        $provider = (string) $this->get('payments.provider', config('payments.provider', 'fake'));

        if (! array_key_exists($provider, (array) config('payments.providers', []))) {
            return 'fake';
        }

        return $provider;
    }

    public function paymentProviderLabel(?string $provider = null): string
    {
        $identifier = $provider ?? $this->paymentProvider();
        $providers = (array) config('payments.providers', []);

        return (string) ($providers[$identifier] ?? ucfirst($identifier));
    }

    public function paystackPublicKey(): ?string
    {
        $stored = $this->get('payments.paystack.public_key');

        if (is_string($stored) && trim($stored) !== '') {
            return trim($stored);
        }

        $fallback = config('payments.paystack.public_key');

        return is_string($fallback) && trim($fallback) !== '' ? trim($fallback) : null;
    }

    public function paystackSecretKey(): ?string
    {
        $stored = $this->getSecret('payments.paystack.secret_key');

        if ($stored !== null && trim($stored) !== '') {
            return trim($stored);
        }

        $fallback = config('payments.paystack.secret_key');

        return is_string($fallback) && trim($fallback) !== '' ? trim($fallback) : null;
    }

    /**
     * @return array{configured: bool, mode: string, public_key: string, public_key_set: bool, secret_key_set: bool, secret_key_hint: string|null, secret_source: string|null, public_source: string|null}
     */
    public function paystackStatus(): array
    {
        $secret = $this->paystackSecretKey();
        $public = $this->paystackPublicKey();
        $storedSecret = $this->hasStoredSecret('payments.paystack.secret_key');
        $storedPublic = is_string($this->get('payments.paystack.public_key'))
            && trim((string) $this->get('payments.paystack.public_key')) !== '';

        return [
            'configured' => $secret !== null,
            'mode' => self::paystackMode($secret, $public),
            'public_key' => $public ?? '',
            'public_key_set' => $public !== null,
            'secret_key_set' => $secret !== null,
            'secret_key_hint' => $secret !== null ? self::maskKey($secret) : null,
            'secret_source' => $storedSecret ? 'settings' : ($secret !== null ? 'env' : null),
            'public_source' => $storedPublic ? 'settings' : ($public !== null ? 'env' : null),
        ];
    }

    public static function paystackMode(?string $secretKey, ?string $publicKey = null): string
    {
        foreach ([$secretKey, $publicKey] as $key) {
            if ($key === null) {
                continue;
            }

            $normalized = strtolower(trim($key));

            if (str_starts_with($normalized, 'sk_live_') || str_starts_with($normalized, 'pk_live_')) {
                return 'live';
            }

            if (str_starts_with($normalized, 'sk_test_') || str_starts_with($normalized, 'pk_test_')) {
                return 'test';
            }
        }

        return 'unknown';
    }

    private static function maskKey(string $key): string
    {
        $trimmed = trim($key);

        if (strlen($trimmed) <= 4) {
            return '••••';
        }

        return '••••'.substr($trimmed, -4);
    }

    public function smsProvider(): string
    {
        $provider = (string) $this->get('sms.provider', config('sms.provider', 'africastalking'));

        if (! array_key_exists($provider, (array) config('sms.providers', []))) {
            $fallback = (string) config('sms.provider', 'africastalking');

            return array_key_exists($fallback, (array) config('sms.providers', [])) ? $fallback : 'africastalking';
        }

        return $provider;
    }

    public function smsProviderLabel(?string $provider = null): string
    {
        $identifier = $provider ?? $this->smsProvider();
        $providers = (array) config('sms.providers', []);

        return (string) ($providers[$identifier] ?? ucfirst($identifier));
    }

    public function smsEnvironment(): string
    {
        $environment = (string) $this->get('sms.environment', config('sms.africastalking.environment', 'sandbox'));

        return in_array($environment, ['sandbox', 'live'], true) ? $environment : 'sandbox';
    }

    public function smsUsername(): ?string
    {
        if ($this->smsEnvironment() === 'sandbox') {
            return 'sandbox';
        }

        $stored = $this->get('sms.username');

        if (is_string($stored) && trim($stored) !== '') {
            return trim($stored);
        }

        $fallback = config('sms.africastalking.username');

        return is_string($fallback) && trim($fallback) !== '' ? trim($fallback) : null;
    }

    public function smsApiKey(): ?string
    {
        $stored = $this->getSecret('sms.africastalking.api_key');

        if ($stored !== null && trim($stored) !== '') {
            return trim($stored);
        }

        $fallback = config('sms.africastalking.api_key');

        return is_string($fallback) && trim($fallback) !== '' ? trim($fallback) : null;
    }

    public function smsSenderId(): ?string
    {
        $stored = $this->get('sms.sender_id');

        if (is_string($stored) && trim($stored) !== '') {
            return trim($stored);
        }

        $fallback = config('sms.africastalking.sender_id');

        return is_string($fallback) && trim($fallback) !== '' ? trim($fallback) : null;
    }

    public function smsNotificationEnabled(string $event): bool
    {
        if (! in_array($event, ['order_placed', 'order_status'], true)) {
            return false;
        }

        $stored = $this->get("sms.notifications.{$event}");

        if ($stored !== null) {
            return (bool) $stored;
        }

        return (bool) config("sms.notifications.{$event}", true);
    }

    public function smsConfigured(): bool
    {
        if ($this->smsProvider() === 'log') {
            return true;
        }

        return $this->smsApiKey() !== null && $this->smsUsername() !== null;
    }

    /**
     * @return array{provider: string, provider_label: string, environment: string, username: string, sender_id: string, configured: bool, api_key_set: bool, api_key_hint: string|null, api_key_source: string|null, notifications: array{order_placed: bool, order_status: bool}}
     */
    public function smsStatus(): array
    {
        $apiKey = $this->smsApiKey();
        $storedSecret = $this->hasStoredSecret('sms.africastalking.api_key');
        $envKey = config('sms.africastalking.api_key');
        $envKeySet = is_string($envKey) && trim($envKey) !== '';

        return [
            'provider' => $this->smsProvider(),
            'provider_label' => $this->smsProviderLabel(),
            'environment' => $this->smsEnvironment(),
            'username' => $this->smsUsername() ?? '',
            'sender_id' => $this->smsSenderId() ?? '',
            'configured' => $this->smsConfigured(),
            'api_key_set' => $apiKey !== null,
            'api_key_hint' => $apiKey !== null ? self::maskKey($apiKey) : null,
            'api_key_source' => $storedSecret ? 'settings' : ($envKeySet ? 'env' : null),
            'notifications' => [
                'order_placed' => $this->smsNotificationEnabled('order_placed'),
                'order_status' => $this->smsNotificationEnabled('order_status'),
            ],
        ];
    }

    /**
     * @return array<int, array{label: string, href: string, visible: bool}>
     */
    public function navigationLinks(string $location): array
    {
        $defaults = (array) config("storefront.navigation.{$location}", []);
        $stored = $this->get("navigation.{$location}", $defaults);

        if (! is_array($stored)) {
            $stored = $defaults;
        }

        $links = [];

        foreach ($stored as $link) {
            if (! is_array($link)) {
                continue;
            }

            $label = trim((string) ($link['label'] ?? ''));
            $href = trim((string) ($link['href'] ?? ''));

            if ($label === '' || $href === '') {
                continue;
            }

            $links[] = [
                'label' => $label,
                'href' => $href,
                'visible' => (bool) ($link['visible'] ?? true),
            ];
        }

        return $links;
    }

    /**
     * @return array{active: bool, text: string, href: string|null}
     */
    public function announcement(): array
    {
        $text = trim((string) $this->get('announcement.text', ''));
        $href = trim((string) $this->get('announcement.href', ''));
        $active = (bool) $this->get('announcement.active', false);

        return [
            'active' => $active && $text !== '',
            'text' => $text,
            'href' => $href !== '' ? $href : null,
        ];
    }

    /**
     * @return array<string, string|null>
     */
    public function social(): array
    {
        $defaults = (array) config('storefront.social', []);
        $links = [];

        foreach (array_keys($defaults) as $network) {
            $value = $this->get("social.{$network}", null);
            $links[$network] = is_string($value) && trim($value) !== '' ? trim($value) : null;
        }

        return $links;
    }

    /**
     * @return array{title: string, description: string, ga4_id: string, gsc_verification: string}
     */
    public function seo(): array
    {
        $defaults = (array) config('storefront.seo', []);

        return [
            'title' => (string) $this->get('seo.meta_title', $defaults['title'] ?? 'Find your next everyday vape'),
            'description' => (string) $this->get('seo.meta_description', $defaults['description'] ?? ''),
            'ga4_id' => trim((string) $this->get('seo.ga4_id', '')),
            'gsc_verification' => trim((string) $this->get('seo.gsc_verification', '')),
        ];
    }


    public function deliveryEnabled(): bool
    {
        return (bool) $this->get('delivery.enabled', true);
    }

    public function pickupLatitude(): ?float
    {
        $value = $this->get('pickup.latitude', config('delivery.pickup.latitude'));

        return is_numeric($value) ? (float) $value : null;
    }

    public function pickupLongitude(): ?float
    {
        $value = $this->get('pickup.longitude', config('delivery.pickup.longitude'));

        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * @return array{latitude: float|null, longitude: float|null}
     */
    public function pickupCoordinates(): array
    {
        return [
            'latitude' => $this->pickupLatitude(),
            'longitude' => $this->pickupLongitude(),
        ];
    }

    public function uberLiveQuotesEnabled(): bool
    {
        return (bool) $this->get('delivery.uber_direct.enabled', true);
    }

    public function codEnabled(): bool
    {
        return (bool) $this->get('payments.cod.enabled', true);
    }

    public function codInstructions(): string
    {
        return (string) $this->get(
            'payments.cod.instructions',
            'Pay in cash when your order is delivered or when you collect it from the store.',
        );
    }

    public function trackingLookup(): string
    {
        $mode = (string) $this->get('tracking.lookup', 'either');

        return in_array($mode, ['email', 'phone', 'either'], true) ? $mode : 'either';
    }

    /**
     * Merge database-stored Uber Direct credentials with config defaults.
     *
     * @return array<string, mixed>
     */
    public function uberDirectConfig(): array
    {
        $defaults = (array) config('delivery.uber_direct', []);

        $environment = (string) $this->get('delivery.uber_direct.environment', $defaults['environment'] ?? 'sandbox');
        $environment = in_array($environment, ['sandbox', 'production'], true) ? $environment : 'sandbox';

        $storedClientId = $this->get('delivery.uber_direct.client_id');
        $storedCustomerId = $this->get('delivery.uber_direct.customer_id');
        $storedSecret = $this->getSecret('delivery.uber_direct.client_secret');

        $config = array_merge($defaults, [
            'environment' => $environment,
            'client_id' => is_string($storedClientId) && trim($storedClientId) !== ''
                ? trim($storedClientId)
                : ($defaults['client_id'] ?? null),
            'client_secret' => $storedSecret !== null && trim($storedSecret) !== ''
                ? trim($storedSecret)
                : ($defaults['client_secret'] ?? null),
            'customer_id' => is_string($storedCustomerId) && trim($storedCustomerId) !== ''
                ? trim($storedCustomerId)
                : ($defaults['customer_id'] ?? null),
        ]);

        if ($environment !== ($defaults['environment'] ?? 'sandbox')) {
            $config['api_base'] = $environment === 'production'
                ? 'https://api.uber.com'
                : 'https://sandbox-api.uber.com';
            $config['auth_base'] = $environment === 'production'
                ? 'https://auth.uber.com'
                : 'https://sandbox-login.uber.com';
        }

        return $config;
    }

    public function uberDirectConfigured(): bool
    {
        $config = $this->uberDirectConfig();

        return filled($config['client_id'] ?? null)
            && filled($config['client_secret'] ?? null)
            && filled($config['customer_id'] ?? null);
    }

    /**
     * @return array{provider: string, configured: bool, environment: string}
     */
    public function uberDirectStatus(): array
    {
        $config = $this->uberDirectConfig();
        $defaults = (array) config('delivery.uber_direct', []);
        $storedSecret = $this->hasStoredSecret('delivery.uber_direct.client_secret');
        $envSecret = filled($defaults['client_secret'] ?? null);
        $clientId = (string) ($config['client_id'] ?? '');
        $customerId = (string) ($config['customer_id'] ?? '');
        $secret = (string) ($config['client_secret'] ?? '');

        return [
            'provider' => (string) ($config['environment'] ?? 'sandbox'),
            'environment' => (string) ($config['environment'] ?? 'sandbox'),
            'configured' => $this->uberDirectConfigured(),
            'enabled' => $this->uberLiveQuotesEnabled(),
            'client_id' => $clientId,
            'customer_id' => $customerId,
            'client_id_source' => filled($this->get('delivery.uber_direct.client_id'))
                ? 'settings'
                : (filled($defaults['client_id'] ?? null) ? 'env' : null),
            'customer_id_source' => filled($this->get('delivery.uber_direct.customer_id'))
                ? 'settings'
                : (filled($defaults['customer_id'] ?? null) ? 'env' : null),
            'client_secret_set' => $secret !== '',
            'client_secret_hint' => $secret !== '' ? self::maskKey($secret) : null,
            'client_secret_source' => $storedSecret ? 'settings' : ($envSecret ? 'env' : null),
        ];
    }
}
