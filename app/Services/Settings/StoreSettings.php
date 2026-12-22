<?php

namespace App\Services\Settings;

use App\Models\Setting;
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
     * @return array{provider: string, flat_rate_fee: int, flat_rate_eta_min: int, flat_rate_eta_max: int}
     */
    public function delivery(): array
    {
        $provider = (string) $this->get('delivery.provider', config('delivery.provider', 'flat_rate'));

        if (! array_key_exists($provider, (array) config('delivery.providers', []))) {
            $provider = 'flat_rate';
        }

        $etaMin = max(1, (int) $this->get('delivery.flat_rate.eta_min', config('delivery.flat_rate.eta_min_minutes', 30)));
        $etaMax = max($etaMin, (int) $this->get('delivery.flat_rate.eta_max', config('delivery.flat_rate.eta_max_minutes', 60)));

        return [
            'provider' => $provider,
            'flat_rate_fee' => max(0, (int) $this->get('delivery.flat_rate.fee', config('delivery.flat_rate.fee', 300))),
            'flat_rate_eta_min' => $etaMin,
            'flat_rate_eta_max' => $etaMax,
        ];
    }

    /**
     * @return array{name: string, phone: string, address: string, city: string}
     */
    public function pickup(): array
    {
        $defaults = (array) config('delivery.pickup', []);

        return [
            'name' => (string) $this->get('pickup.name', $defaults['name'] ?? 'Vape Circuit'),
            'phone' => (string) $this->get('pickup.phone', $defaults['phone'] ?? ''),
            'address' => (string) $this->get('pickup.address', $defaults['address'] ?? ''),
            'city' => (string) $this->get('pickup.city', $defaults['city'] ?? 'Nairobi'),
        ];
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

    /**
     * @return array{provider: string, configured: bool, environment: string}
     */
    public function uberDirectStatus(): array
    {
        $config = (array) config('delivery.uber_direct', []);

        return [
            'provider' => (string) ($config['environment'] ?? 'sandbox'),
            'configured' => filled($config['client_id'] ?? null)
                && filled($config['client_secret'] ?? null)
                && filled($config['customer_id'] ?? null),
            'environment' => (string) ($config['environment'] ?? 'sandbox'),
        ];
    }
}
