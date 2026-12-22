<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'provider' => 'fake',
            'reference' => 'PAY-'.strtoupper(Str::random(10)),
            'amount' => 2800.0,
            'currency' => 'KES',
            'status' => Payment::STATUS_PENDING,
            'authorization_url' => null,
            'provider_transaction_id' => null,
            'channel' => null,
            'gateway_response' => null,
            'gateway_payload' => null,
            'paid_at' => null,
            'failure_reason' => null,
            'review_reason' => null,
            'refunded_amount' => 0,
            'refunded_at' => null,
            'refunded_by_id' => null,
            'refund_reference' => null,
            'refund_note' => null,
        ];
    }

    public function successful(): static
    {
        return $this->state(fn (): array => [
            'status' => Payment::STATUS_SUCCESSFUL,
            'channel' => 'card',
            'paid_at' => now(),
            'provider_transaction_id' => 'T'.fake()->numerify('##########'),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (): array => [
            'status' => Payment::STATUS_FAILED,
            'failure_reason' => 'Declined by issuer',
        ]);
    }

    public function needsReview(?string $reason = null): static
    {
        return $this->state(fn (): array => [
            'status' => Payment::STATUS_NEEDS_REVIEW,
            'review_reason' => $reason ?? 'Amount mismatch on verification.',
        ]);
    }
}
