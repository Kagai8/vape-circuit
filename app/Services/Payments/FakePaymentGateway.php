<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class FakePaymentGateway implements PaymentGateway
{
    public function identifier(): string
    {
        return 'fake';
    }

    public function initialize(PaymentRequest $request): PaymentSession
    {
        $state = [
            'reference' => $request->reference,
            'amount_minor' => Payment::toMinorUnits($request->amount),
            'currency' => $request->currency,
            'email' => $request->email,
            'customer_name' => $request->customerName,
            'callback_url' => $request->callbackUrl,
            'metadata' => $request->metadata,
            'outcome' => (string) config('payments.fake.default_outcome', 'success'),
            'channel' => 'card',
            'paid_at' => null,
        ];

        $this->store($request->reference, $state);

        return new PaymentSession(
            reference: $request->reference,
            authorizationUrl: route('payments.fake.checkout', ['reference' => $request->reference]),
            accessCode: 'fake_'.substr(sha1($request->reference), 0, 12),
            raw: $state,
        );
    }

    public function verify(string $reference): PaymentResult
    {
        $state = $this->state($reference);

        if ($state === null) {
            throw new PaymentGatewayException('We could not find this fake payment session.');
        }

        return $this->resultFromState($state);
    }

    public function webhook(Request $request): PaymentWebhook
    {
        $raw = $request->getContent();
        $expected = hash_hmac('sha256', $raw, (string) config('payments.fake.webhook_secret', 'vc-fake-webhook-secret'));
        $signature = (string) $request->header('X-Fake-Signature', '');

        if ($signature === '' || ! hash_equals($expected, $signature)) {
            throw new InvalidWebhookSignatureException('Invalid fake gateway webhook signature.');
        }

        $payload = json_decode($raw, true);

        if (! is_array($payload)) {
            throw new PaymentGatewayException('Malformed fake gateway webhook payload.');
        }

        $eventType = (string) ($payload['event'] ?? 'unknown');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $reference = isset($data['reference']) ? (string) $data['reference'] : null;

        $status = match ($eventType) {
            'charge.success' => PaymentWebhook::STATUS_SUCCESSFUL,
            'charge.failed' => PaymentWebhook::STATUS_FAILED,
            default => PaymentWebhook::STATUS_IGNORED,
        };

        $eventId = isset($payload['id']) && is_string($payload['id']) && $payload['id'] !== ''
            ? $payload['id']
            : hash('sha256', $raw);

        return new PaymentWebhook(
            eventId: $eventId,
            type: $eventType,
            status: $status,
            reference: $reference,
            amountMinor: isset($data['amount']) ? (int) $data['amount'] : null,
            currency: isset($data['currency']) ? strtoupper((string) $data['currency']) : null,
            gatewayReference: isset($data['id']) ? (string) $data['id'] : null,
            channel: isset($data['channel']) ? (string) $data['channel'] : null,
            paidAt: $this->parseDate($data['paid_at'] ?? null),
            gatewayResponse: isset($data['gateway_response']) ? (string) $data['gateway_response'] : null,
            metadata: is_array($data['metadata'] ?? null) ? $data['metadata'] : [],
            raw: $payload,
        );
    }

    /**
     * Change the outcome the fake checkout page or verify() will report.
     */
    public function simulate(string $reference, string $outcome): bool
    {
        $state = $this->state($reference);

        if ($state === null) {
            return false;
        }

        $state['outcome'] = $outcome;
        $state['paid_at'] = $outcome === 'success' ? now()->toIso8601String() : null;
        $this->store($reference, $state);

        return true;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function state(string $reference): ?array
    {
        $state = Cache::get($this->cacheKey($reference));

        if (is_array($state)) {
            return $state;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function store(string $reference, array $state): void
    {
        Cache::put(
            $this->cacheKey($reference),
            $state,
            now()->addMinutes(max(1, (int) config('payments.fake.state_ttl_minutes', 120))),
        );
    }

    private function cacheKey(string $reference): string
    {
        return 'payments.fake.'.$reference;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function resultFromState(array $state): PaymentResult
    {
        $outcome = (string) ($state['outcome'] ?? 'success');

        [$status, $gatewayResponse] = match ($outcome) {
            'success' => [PaymentResult::STATUS_SUCCESSFUL, 'Approved'],
            'failed' => [PaymentResult::STATUS_FAILED, 'Declined by fake gateway'],
            'cancelled' => [PaymentResult::STATUS_FAILED, 'Payment cancelled by customer'],
            default => [PaymentResult::STATUS_PENDING, 'Awaiting confirmation'],
        };

        return new PaymentResult(
            status: $status,
            reference: (string) ($state['reference'] ?? ''),
            amountMinor: (int) ($state['amount_minor'] ?? 0),
            currency: (string) ($state['currency'] ?? 'KES'),
            gatewayReference: 'FAKE-'.strtoupper(substr(sha1((string) ($state['reference'] ?? '')), 0, 10)),
            channel: isset($state['channel']) ? (string) $state['channel'] : null,
            paidAt: $status === PaymentResult::STATUS_SUCCESSFUL
                ? $this->parseDate($state['paid_at'] ?? null) ?? now()
                : null,
            gatewayResponse: $gatewayResponse,
            metadata: is_array($state['metadata'] ?? null) ? $state['metadata'] : [],
            raw: $state,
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
}
