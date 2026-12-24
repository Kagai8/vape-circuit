<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\StoreSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function edit(StoreSettings $settings): Response
    {
        $delivery = $settings->delivery();
        $pickup = $settings->pickup();
        $contact = $settings->contact();
        $payments = $settings->payments();
        $sms = $settings->smsStatus();
        $publicBase = rtrim((string) config('app.public_url', ''), '/');
        $webhookUrl = $publicBase !== ''
            ? $publicBase.route('payments.webhook', ['provider' => 'paystack'], false)
            : route('payments.webhook', ['provider' => 'paystack']);

        return Inertia::render('admin/settings/index', [
            'settings' => [
                'delivery_provider' => $delivery['provider'],
                'flat_rate_fee' => $delivery['flat_rate_fee'],
                'flat_rate_per_km' => $delivery['flat_rate_per_km'],
                'flat_rate_eta_min' => $delivery['flat_rate_eta_min'],
                'flat_rate_eta_max' => $delivery['flat_rate_eta_max'],
                'own_driver_fee' => $delivery['own_driver_fee'],
                'own_driver_per_km' => $delivery['own_driver_per_km'],
                'own_driver_eta_min' => $delivery['own_driver_eta_min'],
                'own_driver_eta_max' => $delivery['own_driver_eta_max'],
                'pickup_name' => $pickup['name'],
                'pickup_phone' => $pickup['phone'],
                'pickup_building' => $pickup['building'],
                'pickup_address' => $pickup['address'],
                'pickup_area' => $pickup['area'],
                'pickup_city' => $pickup['city'],
                'pickup_latitude' => $settings->pickupLatitude(),
                'pickup_longitude' => $settings->pickupLongitude(),
                'delivery_enabled' => $settings->deliveryEnabled(),
                'delivery_live_quotes' => $settings->uberLiveQuotesEnabled(),
                'contact_email' => $contact['email'],
                'contact_location' => $contact['location'],
                'contact_hours' => $contact['hours'],
                'contact_whatsapp' => $contact['whatsapp'] ?? '',
                'payment_provider' => $payments['provider'],
                'paystack_public_key' => $payments['paystack']['public_key'],
                'cod_enabled' => $settings->codEnabled(),
                'cod_instructions' => $settings->codInstructions(),
                'tracking_lookup' => $settings->trackingLookup(),
                'sms_provider' => $sms['provider'],
                'sms_environment' => $sms['environment'],
                'sms_username' => $sms['username'],
                'sms_sender_id' => $sms['sender_id'],
                'sms_notify_order_placed' => $sms['notifications']['order_placed'],
                'sms_notify_order_status' => $sms['notifications']['order_status'],
            ],
            'providers' => collect((array) config('delivery.providers', []))
                ->map(fn (string $label, string $value): array => [
                    'value' => $value,
                    'label' => $label,
                ])
                ->values()
                ->all(),
            'uber' => $settings->uberDirectStatus(),
            'payments' => [
                'provider' => $payments['provider'],
                'configured' => $payments['configured'],
                'providers' => collect((array) config('payments.providers', []))
                    ->map(fn (string $label, string $value): array => [
                        'value' => $value,
                        'label' => $label,
                    ])
                    ->values()
                    ->all(),
                'paystack' => $payments['paystack'],
                'webhook_url' => $webhookUrl,
                'webhook_local_url' => route('payments.webhook', ['provider' => 'paystack'], false),
                'public_url_configured' => $publicBase !== '',
                'fake_checkout_enabled' => ! app()->isProduction(),
            ],
            'sms' => [
                ...$sms,
                'providers' => collect((array) config('sms.providers', []))
                    ->map(fn (string $label, string $value): array => [
                        'value' => $value,
                        'label' => $label,
                    ])
                    ->values()
                    ->all(),
                'simulator_url' => config('sms.africastalking.simulator_url'),
            ],
        ]);
    }

    public function update(Request $request, StoreSettings $settings, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'delivery_provider' => ['required', Rule::in(array_keys((array) config('delivery.providers', [])))],
            'flat_rate_fee' => ['required', 'integer', 'min:0', 'max:100000'],
            'flat_rate_per_km' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'flat_rate_eta_min' => ['required', 'integer', 'min:1', 'max:600'],
            'flat_rate_eta_max' => ['required', 'integer', 'min:1', 'max:600', 'gte:flat_rate_eta_min'],
            'own_driver_fee' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'own_driver_per_km' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'own_driver_eta_min' => ['sometimes', 'integer', 'min:1', 'max:600'],
            'own_driver_eta_max' => ['sometimes', 'integer', 'min:1', 'max:600', 'gte:own_driver_eta_min'],
            'pickup_name' => ['required', 'string', 'max:120'],
            'pickup_phone' => ['required', 'string', 'max:30'],
            'pickup_building' => ['sometimes', 'required', 'string', 'max:160'],
            'pickup_address' => ['required', 'string', 'max:255'],
            'pickup_area' => ['sometimes', 'required', 'string', 'max:120'],
            'pickup_city' => ['required', 'string', 'max:120'],
            'contact_email' => ['required', 'string', 'email', 'max:190'],
            'contact_location' => ['required', 'string', 'max:160'],
            'contact_hours' => ['required', 'string', 'max:120'],
            'contact_whatsapp' => ['nullable', 'string', 'max:40'],
            'payment_provider' => ['sometimes', 'required', Rule::in(array_keys((array) config('payments.providers', [])))],
            'paystack_public_key' => ['nullable', 'string', 'max:190'],
            'paystack_secret_key' => ['nullable', 'string', 'max:190'],
            'remove_paystack_secret' => ['sometimes', 'boolean'],
            'sms_provider' => ['sometimes', 'required', Rule::in(array_keys((array) config('sms.providers', [])))],
            'sms_environment' => ['sometimes', 'required', Rule::in(['sandbox', 'live'])],
            'sms_username' => ['nullable', 'string', 'max:60'],
            'sms_sender_id' => ['nullable', 'string', 'max:11', 'regex:/^[A-Za-z0-9]+$/'],
            'sms_api_key' => ['nullable', 'string', 'max:255'],
            'remove_sms_api_key' => ['sometimes', 'boolean'],
            'sms_notify_order_placed' => ['sometimes', 'boolean'],
            'sms_notify_order_status' => ['sometimes', 'boolean'],
            'delivery_enabled' => ['sometimes', 'boolean'],
            'delivery_live_quotes' => ['sometimes', 'boolean'],
            'pickup_latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'pickup_longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'cod_enabled' => ['sometimes', 'boolean'],
            'cod_instructions' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tracking_lookup' => ['sometimes', 'required', Rule::in(['email', 'phone', 'either'])],
            'uber_environment' => ['sometimes', 'required', Rule::in(['sandbox', 'production'])],
            'uber_client_id' => ['sometimes', 'nullable', 'string', 'max:190'],
            'uber_client_secret' => ['sometimes', 'nullable', 'string', 'max:255'],
            'uber_customer_id' => ['sometimes', 'nullable', 'string', 'max:190'],
            'remove_uber_client_secret' => ['sometimes', 'boolean'],
        ], [
            'sms_sender_id.max' => 'The SMS sender ID must be 11 characters or fewer.',
            'sms_sender_id.regex' => 'The SMS sender ID must use letters and numbers only, with no spaces.',
        ]);

        $removeSecret = ! empty($validated['remove_paystack_secret']);
        $publicKey = null;
        $secretKey = null;
        $errors = [];

        if (array_key_exists('paystack_public_key', $validated)) {
            $publicKey = trim((string) ($validated['paystack_public_key'] ?? ''));

            if ($publicKey !== '' && ! preg_match('/^pk_(test|live)_/', $publicKey)) {
                $errors['paystack_public_key'] = 'The Paystack public key should start with pk_test_ or pk_live_.';
            }
        }

        if (! $removeSecret && ! empty($validated['paystack_secret_key'])) {
            $candidateSecret = trim((string) $validated['paystack_secret_key']);

            if (preg_match('/^sk_(test|live)_/', $candidateSecret)) {
                $secretKey = $candidateSecret;
            } else {
                $errors['paystack_secret_key'] = 'The Paystack secret key should start with sk_test_ or sk_live_.';
            }
        }

        if (
            ! isset($errors['paystack_secret_key'])
            && array_key_exists('payment_provider', $validated)
            && $validated['payment_provider'] === 'paystack'
        ) {
            $hasSecret = $secretKey !== null
                || ($removeSecret
                    ? filled(config('payments.paystack.secret_key'))
                    : $settings->paystackSecretKey() !== null);

            if (! $hasSecret) {
                $errors['payment_provider'] = $removeSecret
                    ? 'Paystack needs a secret key. Add a new secret key or switch the payment provider first.'
                    : 'Add a Paystack secret key before switching the payment provider to Paystack.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $smsProviderCandidate = array_key_exists('sms_provider', $validated)
            ? (string) $validated['sms_provider']
            : $settings->smsProvider();
        $smsEnvironmentCandidate = array_key_exists('sms_environment', $validated)
            ? (string) $validated['sms_environment']
            : $settings->smsEnvironment();

        if (array_key_exists('sms_provider', $validated) || array_key_exists('sms_environment', $validated)) {
            if (app()->isProduction() && $smsProviderCandidate === 'log') {
                $errors['sms_provider'] = 'The log-only SMS provider is available in local and testing environments only.';
            }

            if ($smsProviderCandidate === 'africastalking' && $smsEnvironmentCandidate === 'live') {
                $username = trim((string) ($validated['sms_username'] ?? ''));

                if ($username === '') {
                    $errors['sms_username'] = "Enter your Africa's Talking account username for live SMS.";
                } elseif (strtolower($username) === 'sandbox') {
                    $errors['sms_username'] = "Use your live Africa's Talking account username, not “sandbox”.";
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $deliveryUpdates = [
            'delivery.provider' => $validated['delivery_provider'],
            'delivery.flat_rate.fee' => (int) $validated['flat_rate_fee'],
            'delivery.flat_rate.eta_min' => (int) $validated['flat_rate_eta_min'],
            'delivery.flat_rate.eta_max' => (int) $validated['flat_rate_eta_max'],
        ];

        if (array_key_exists('flat_rate_per_km', $validated)) {
            $deliveryUpdates['delivery.flat_rate.per_km'] = (int) $validated['flat_rate_per_km'];
        }

        if (array_key_exists('own_driver_fee', $validated)) {
            $deliveryUpdates['delivery.own_driver.fee'] = (int) $validated['own_driver_fee'];
        }

        if (array_key_exists('own_driver_per_km', $validated)) {
            $deliveryUpdates['delivery.own_driver.per_km'] = (int) $validated['own_driver_per_km'];
        }

        if (array_key_exists('own_driver_eta_min', $validated)) {
            $deliveryUpdates['delivery.own_driver.eta_min'] = (int) $validated['own_driver_eta_min'];
        }

        if (array_key_exists('own_driver_eta_max', $validated)) {
            $deliveryUpdates['delivery.own_driver.eta_max'] = (int) $validated['own_driver_eta_max'];
        }

        $settings->setMany([
            ...$deliveryUpdates,
            'pickup.name' => $validated['pickup_name'],
            'pickup.phone' => $validated['pickup_phone'],
            'pickup.address' => $validated['pickup_address'],
            'pickup.city' => $validated['pickup_city'],
            'contact.email' => $validated['contact_email'],
            'contact.location' => $validated['contact_location'],
            'contact.hours' => $validated['contact_hours'],
            'contact.whatsapp' => $validated['contact_whatsapp'] ?? null,
        ]);

        if (array_key_exists('pickup_building', $validated)) {
            $settings->set('pickup.building', trim((string) $validated['pickup_building']));
        }

        if (array_key_exists('pickup_area', $validated)) {
            $settings->set('pickup.area', trim((string) $validated['pickup_area']));
        }

        if ($publicKey !== null) {
            $settings->set('payments.paystack.public_key', $publicKey !== '' ? $publicKey : null);
        }

        if ($removeSecret) {
            $settings->forget('payments.paystack.secret_key');
        } elseif ($secretKey !== null) {
            $settings->setSecret('payments.paystack.secret_key', $secretKey);
        }

        if (array_key_exists('payment_provider', $validated)) {
            $settings->set('payments.provider', $validated['payment_provider']);
        }

        if (array_key_exists('sms_provider', $validated)) {
            $settings->set('sms.provider', $validated['sms_provider']);
        }

        if (array_key_exists('sms_environment', $validated)) {
            $settings->set('sms.environment', $smsEnvironmentCandidate);

            if ($smsEnvironmentCandidate === 'sandbox') {
                $settings->set('sms.username', 'sandbox');
            } else {
                $username = trim((string) ($validated['sms_username'] ?? ''));
                $settings->set('sms.username', $username !== '' ? $username : null);
            }
        } elseif (array_key_exists('sms_username', $validated) && $smsEnvironmentCandidate === 'live') {
            $username = trim((string) ($validated['sms_username'] ?? ''));
            $settings->set('sms.username', $username !== '' ? $username : null);
        }

        if (array_key_exists('sms_sender_id', $validated)) {
            $senderId = trim((string) ($validated['sms_sender_id'] ?? ''));
            $settings->set('sms.sender_id', $senderId !== '' ? $senderId : null);
        }

        $removeSmsKey = ! empty($validated['remove_sms_api_key']);

        if ($removeSmsKey) {
            $settings->forget('sms.africastalking.api_key');
        } elseif (! empty($validated['sms_api_key'])) {
            $settings->setSecret('sms.africastalking.api_key', trim((string) $validated['sms_api_key']));
        }

        if (array_key_exists('sms_notify_order_placed', $validated)) {
            $settings->set('sms.notifications.order_placed', (bool) $validated['sms_notify_order_placed']);
        }

        if (array_key_exists('sms_notify_order_status', $validated)) {
            $settings->set('sms.notifications.order_status', (bool) $validated['sms_notify_order_status']);
        }

        if (array_key_exists('delivery_enabled', $validated)) {
            $settings->set('delivery.enabled', (bool) $validated['delivery_enabled']);
        }

        if (array_key_exists('delivery_live_quotes', $validated)) {
            $settings->set('delivery.uber_direct.enabled', (bool) $validated['delivery_live_quotes']);
        }

        if (array_key_exists('pickup_latitude', $validated)) {
            $settings->set('pickup.latitude', $validated['pickup_latitude'] !== null ? (float) $validated['pickup_latitude'] : null);
        }

        if (array_key_exists('pickup_longitude', $validated)) {
            $settings->set('pickup.longitude', $validated['pickup_longitude'] !== null ? (float) $validated['pickup_longitude'] : null);
        }

        if (array_key_exists('cod_enabled', $validated)) {
            $settings->set('payments.cod.enabled', (bool) $validated['cod_enabled']);
        }

        if (array_key_exists('cod_instructions', $validated)) {
            $instructions = trim((string) ($validated['cod_instructions'] ?? ''));
            $settings->set('payments.cod.instructions', $instructions !== '' ? $instructions : null);
        }

        if (array_key_exists('tracking_lookup', $validated)) {
            $settings->set('tracking.lookup', $validated['tracking_lookup']);
        }

        if (array_key_exists('uber_environment', $validated)) {
            $settings->set('delivery.uber_direct.environment', $validated['uber_environment']);
        }

        if (array_key_exists('uber_client_id', $validated)) {
            $clientId = trim((string) ($validated['uber_client_id'] ?? ''));
            $settings->set('delivery.uber_direct.client_id', $clientId !== '' ? $clientId : null);
        }

        if (array_key_exists('uber_customer_id', $validated)) {
            $customerId = trim((string) ($validated['uber_customer_id'] ?? ''));
            $settings->set('delivery.uber_direct.customer_id', $customerId !== '' ? $customerId : null);
        }

        $removeUberSecret = ! empty($validated['remove_uber_client_secret']);

        if ($removeUberSecret) {
            $settings->forget('delivery.uber_direct.client_secret');
        } elseif (! empty($validated['uber_client_secret'])) {
            $settings->setSecret('delivery.uber_direct.client_secret', trim((string) $validated['uber_client_secret']));
        }

        $changed = array_keys(array_filter([
            'delivery' => true,
            'pickup' => true,
            'contact' => true,
            'payment_provider' => array_key_exists('payment_provider', $validated),
            'paystack_public_key' => $publicKey !== null,
            'paystack_secret_key' => $secretKey !== null || $removeSecret,
            'sms_provider' => array_key_exists('sms_provider', $validated),
            'sms_environment' => array_key_exists('sms_environment', $validated),
            'sms_username' => array_key_exists('sms_username', $validated),
            'sms_sender_id' => array_key_exists('sms_sender_id', $validated),
            'sms_api_key' => $removeSmsKey || ! empty($validated['sms_api_key']),
            'sms_notifications' => array_key_exists('sms_notify_order_placed', $validated) || array_key_exists('sms_notify_order_status', $validated),
            'delivery_options' => array_key_exists('delivery_enabled', $validated) || array_key_exists('delivery_live_quotes', $validated),
            'pickup_coordinates' => array_key_exists('pickup_latitude', $validated) || array_key_exists('pickup_longitude', $validated),
            'cod' => array_key_exists('cod_enabled', $validated) || array_key_exists('cod_instructions', $validated),
            'tracking_lookup' => array_key_exists('tracking_lookup', $validated),
            'uber_credentials' => array_key_exists('uber_environment', $validated)
                || array_key_exists('uber_client_id', $validated)
                || array_key_exists('uber_customer_id', $validated)
                || $removeUberSecret
                || ! empty($validated['uber_client_secret']),
        ], fn (bool $value): bool => $value));

        $audit->record($request, 'settings.updated', 'Updated store settings: '.implode(', ', $changed), null, [
            'changed_keys' => $changed,
        ]);

        return back()->with('success', 'Settings saved.');
    }
}
