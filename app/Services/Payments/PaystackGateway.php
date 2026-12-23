<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Services\Settings\StoreSettings;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class PaystackGateway implements PaymentGateway
{
    public function __construct(private readonly StoreSettings $settings) {}

    public function identifier(): string
    {
        return 'paystack';
    }

    public function initialize(PaymentRequest $request): PaymentSession
    {
        $payload = [
            'email' => $request->email,
            'amount' => Payment::toMinorUnits($request->amount),
            'currency' => $request->currency,
            'reference' => $request->reference,
            'callback_url' => $request->callbackUrl,
            'metadata' => $request->metadata,
        ];

        if ($request->channels !== null && $request->channels !== []) {
            $payload['channels'] = $request->channels;
        }

        $response = $this->client()->post('/transaction/initialize', $payload);

        if ($response->failed() || $response->json('status') !== true) {
            throw new PaymentGatewayException(
                'We could not start a payment with Paystack right now. Please try again.',
            );
        }

        $data = $response->json('data');

        if (! is_array($data) || ! is_string($data['authorization_url'] ?? null) || $data['authorization_url'] === '') {
            throw new PaymentGatewayException(
                'Paystack did not return a payment page. Please try again.',
            );
        }

        return new PaymentSession(
            reference: (string) ($data['reference'] ?? $request->reference),
            authorizationUrl: $data['authorization_url'],
            accessCode: is_string($data['access_code'] ?? null) ? $data['access_code'] : null,
            raw: $data,
        );
    }

    public function verify(string $reference): PaymentResult
    {
        $response = $this->client()->get('/transaction/verify/'.rawurlencode($reference));

        if ($response->failed() || $response->json('status') !== true) {
            throw new PaymentGatewayException(
                'We could not verify this payment with Paystack right now.',
            );
        }

        $data = $response->json('data');

        if (! is_array($data)) {
            throw new PaymentGatewayException(
                'Paystack returned an unexpected verification response.',
            );
        }

        return $this->resultFromData($data, $reference);
    }

    public function webhook(Request $request): PaymentWebhook
    {
        $secret = $this->secretKey();
        $raw = $request->getContent();
        $signature = (string) $request->header('X-Paystack-Signature', '');
        $computed = hash_hmac('sha512', $raw, $secret);

        if ($signature === '' || ! hash_equals($computed, $signature)) {
            throw new InvalidWebhookSignatureException('Invalid Paystack webhook signature.');
        }

        $payload = json_decode($raw, true);

        if (! is_array($payload)) {
            throw new PaymentGatewayException('Malformed Paystack webhook payload.');
        }

        $eventType = (string) ($payload['event'] ?? 'unknown');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $reference = isset($data['reference']) ? (string) $data['reference'] : null;

        $status = match ($eventType) {
            'charge.success' => strtolower((string) ($data['status'] ?? 'success')) === 'success'
                ? PaymentWebhook::STATUS_SUCCESSFUL
                : PaymentWebhook::STATUS_PENDING,
            'charge.failed' => PaymentWebhook::STATUS_FAILED,
            default => PaymentWebhook::STATUS_IGNORED,
        };

        $parsed = $this->resultFromData($data, $reference);

        return new PaymentWebhook(
            eventId: hash('sha256', $raw),
            type: $eventType,
            status: $status,
            reference: $reference !== null && $reference !== '' ? $reference : null,
            amountMinor: isset($data['amount']) ? (int) $data['amount'] : null,
            currency: isset($data['currency']) ? strtoupper((string) $data['currency']) : null,
            gatewayReference: $parsed->gatewayReference,
            channel: $parsed->channel,
            paidAt: $parsed->paidAt,
            gatewayResponse: $parsed->gatewayResponse,
            metadata: $parsed->metadata,
            raw: $payload,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resultFromData(array $data, ?string $fallbackReference = null): PaymentResult
    {
        $paystackStatus = strtolower((string) ($data['status'] ?? 'pending'));

        $status = match ($paystackStatus) {
            'success' => PaymentResult::STATUS_SUCCESSFUL,
            'failed', 'abandoned', 'reversed' => PaymentResult::STATUS_FAILED,
            default => PaymentResult::STATUS_PENDING,
        };

        return new PaymentResult(
            status: $status,
            reference: (string) ($data['reference'] ?? $fallbackReference ?? ''),
            amountMinor: isset($data['amount']) ? (int) $data['amount'] : 0,
            currency: isset($data['currency']) ? strtoupper((string) $data['currency']) : '',
            gatewayReference: isset($data['id']) ? (string) $data['id'] : null,
            channel: is_string($data['channel'] ?? null) ? $data['channel'] : null,
            paidAt: $this->parseDate($data['paid_at'] ?? null),
            gatewayResponse: is_string($data['gateway_response'] ?? null) ? $data['gateway_response'] : null,
            metadata: is_array($data['metadata'] ?? null) ? $data['metadata'] : [],
            raw: $data,
        );
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function secretKey(): string
    {
        $key = $this->settings->paystackSecretKey();

        if ($key === null) {
            throw new PaymentGatewayException(
                'Paystack is not configured. Add your Paystack secret key in admin settings.',
            );
        }

        return $key;
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl((string) config('payments.paystack.base_url', 'https://api.paystack.co'))
            ->withToken($this->secretKey())
            ->acceptJson()
            ->asJson()
            ->timeout(max(1, (int) config('payments.paystack.timeout', 15)))
            ->connectTimeout(max(1, (int) config('payments.paystack.connect_timeout', 5)));
    }
}
