<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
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

        return Inertia::render('admin/settings/index', [
            'settings' => [
                'delivery_provider' => $delivery['provider'],
                'flat_rate_fee' => $delivery['flat_rate_fee'],
                'flat_rate_eta_min' => $delivery['flat_rate_eta_min'],
                'flat_rate_eta_max' => $delivery['flat_rate_eta_max'],
                'pickup_name' => $pickup['name'],
                'pickup_phone' => $pickup['phone'],
                'pickup_address' => $pickup['address'],
                'pickup_city' => $pickup['city'],
                'contact_email' => $contact['email'],
                'contact_location' => $contact['location'],
                'contact_hours' => $contact['hours'],
                'contact_whatsapp' => $contact['whatsapp'] ?? '',
                'payment_provider' => $payments['provider'],
                'paystack_public_key' => $payments['paystack']['public_key'],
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
                'webhook_url' => route('payments.webhook', ['provider' => 'paystack']),
                'fake_checkout_enabled' => ! app()->isProduction(),
            ],
        ]);
    }

    public function update(Request $request, StoreSettings $settings): RedirectResponse
    {
        $validated = $request->validate([
            'delivery_provider' => ['required', Rule::in(array_keys((array) config('delivery.providers', [])))],
            'flat_rate_fee' => ['required', 'integer', 'min:0', 'max:100000'],
            'flat_rate_eta_min' => ['required', 'integer', 'min:1', 'max:600'],
            'flat_rate_eta_max' => ['required', 'integer', 'min:1', 'max:600', 'gte:flat_rate_eta_min'],
            'pickup_name' => ['required', 'string', 'max:120'],
            'pickup_phone' => ['required', 'string', 'max:30'],
            'pickup_address' => ['required', 'string', 'max:255'],
            'pickup_city' => ['required', 'string', 'max:120'],
            'contact_email' => ['required', 'string', 'email', 'max:190'],
            'contact_location' => ['required', 'string', 'max:160'],
            'contact_hours' => ['required', 'string', 'max:120'],
            'contact_whatsapp' => ['nullable', 'string', 'max:40'],
            'payment_provider' => ['sometimes', 'required', Rule::in(array_keys((array) config('payments.providers', [])))],
            'paystack_public_key' => ['nullable', 'string', 'max:190'],
            'paystack_secret_key' => ['nullable', 'string', 'max:190'],
            'remove_paystack_secret' => ['sometimes', 'boolean'],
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

        $settings->setMany([
            'delivery.provider' => $validated['delivery_provider'],
            'delivery.flat_rate.fee' => (int) $validated['flat_rate_fee'],
            'delivery.flat_rate.eta_min' => (int) $validated['flat_rate_eta_min'],
            'delivery.flat_rate.eta_max' => (int) $validated['flat_rate_eta_max'],
            'pickup.name' => $validated['pickup_name'],
            'pickup.phone' => $validated['pickup_phone'],
            'pickup.address' => $validated['pickup_address'],
            'pickup.city' => $validated['pickup_city'],
            'contact.email' => $validated['contact_email'],
            'contact.location' => $validated['contact_location'],
            'contact.hours' => $validated['contact_hours'],
            'contact.whatsapp' => $validated['contact_whatsapp'] ?? null,
        ]);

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

        return back()->with('success', 'Settings saved.');
    }
}
