<?php

namespace Database\Factories;

use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        $subtotal = 2500.0;

        return [
            'order_number' => 'VC-'.now()->format('ymd').'-'.strtoupper(Str::random(6)),
            'user_id' => null,
            'idempotency_key' => (string) Str::uuid(),
            'status' => Order::STATUS_PENDING_PAYMENT,
            'customer_name' => fake()->name(),
            'customer_email' => fake()->safeEmail(),
            'customer_phone' => '+2547'.fake()->numerify('########'),
            'delivery_notes' => null,
            'currency' => 'KES',
            'subtotal' => $subtotal,
            'delivery_fee' => 300.0,
            'total' => $subtotal + 300.0,
            'delivery_provider' => 'flat_rate',
            'delivery_quote_id' => 'flat_'.Str::lower(Str::random(20)),
            'delivery_eta_min' => 30,
            'delivery_eta_max' => 60,
            'delivery_quote_expires_at' => now()->addMinutes(15),
            'delivery_address' => [
                'line1' => '12 Waiyaki Way',
                'line2' => null,
                'area' => 'Westlands',
                'city' => 'Nairobi',
                'postal_code' => '00100',
                'formatted' => '12 Waiyaki Way, Westlands, Nairobi, Kenya',
                'notes' => null,
            ],
            'delivery_quote' => [
                'provider' => 'flat_rate',
                'provider_label' => 'Local flat-rate estimate',
                'quote_id' => 'flat_'.Str::lower(Str::random(20)),
                'fee' => 300.0,
                'fee_label' => 'KES 300',
                'currency' => 'KES',
                'eta_min' => 30,
                'eta_max' => 60,
                'eta_label' => '30–60 min',
                'expires_at' => now()->addMinutes(15)->toIso8601String(),
            ],
            'stock_reserved_until' => now()->addMinutes((int) config('storefront.checkout.reservation_minutes', 30)),
            'stock_released_at' => null,
            'placed_at' => now(),
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'status' => Order::STATUS_EXPIRED,
            'stock_released_at' => now(),
            'stock_reserved_until' => now()->subHour(),
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (): array => [
            'status' => Order::STATUS_PAID,
            'paid_at' => now(),
            'stock_confirmed_at' => now(),
        ]);
    }

    public function paymentReview(): static
    {
        return $this->state(fn (): array => [
            'status' => Order::STATUS_PAYMENT_REVIEW,
        ]);
    }
}
