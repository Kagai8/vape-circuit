<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Checkout\OrderLifecycleService;
use App\Services\Checkout\OrderPlacementService;
use App\Services\Settings\StoreSettings;
use App\Support\Kes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ManualOrderService
{
    public function __construct(
        private readonly OrderLifecycleService $lifecycle,
        private readonly StoreSettings $settings,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{order: Order, payment: ?Payment}
     */
    public function create(User $actor, array $data): array
    {
        return DB::transaction(function () use ($actor, $data): array {
            $requested = [];

            foreach ((array) ($data['items'] ?? []) as $line) {
                $variantId = (int) ($line['variant_id'] ?? 0);
                $quantity = (int) ($line['quantity'] ?? 0);

                if ($variantId < 1 || $quantity < 1) {
                    continue;
                }

                $requested[$variantId] = ($requested[$variantId] ?? 0) + $quantity;
            }

            if ($requested === []) {
                throw ValidationException::withMessages(['items' => 'Add at least one product variant to the order.']);
            }

            $variantIds = array_keys($requested);
            sort($variantIds);
            $variants = ProductVariant::query()
                ->whereIn('id', $variantIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $visibleProductIds = Product::query()
                ->visible()
                ->whereIn('id', $variants->pluck('product_id')->unique()->values())
                ->pluck('id')
                ->flip();

            $lines = [];
            $subtotal = 0.0;

            foreach ($requested as $variantId => $quantity) {
                $variant = $variants->get($variantId);

                if ($variant === null || ! $variant->is_active || ! $visibleProductIds->has($variant->product_id)) {
                    throw ValidationException::withMessages(['items' => 'One of the selected variants is not available for sale.']);
                }

                $stock = (int) $variant->stock;

                if ($quantity > $stock) {
                    throw ValidationException::withMessages([
                        'items' => $stock <= 0
                            ? "{$variant->sku} is out of stock."
                            : "Only {$stock} of {$variant->sku} left in stock.",
                    ]);
                }

                $unitPrice = round((float) $variant->price, 2);
                $lineTotal = round($unitPrice * $quantity, 2);
                $subtotal += $lineTotal;
                $lines[] = [
                    'variant' => $variant,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                ];
            }

            $subtotal = round($subtotal, 2);
            $method = ($data['delivery_method'] ?? Order::METHOD_DELIVERY) === Order::METHOD_PICKUP
                ? Order::METHOD_PICKUP
                : Order::METHOD_DELIVERY;
            $deliveryFee = $method === Order::METHOD_PICKUP ? 0.0 : round(max(0, (float) ($data['delivery_fee'] ?? 0)), 2);
            $total = round($subtotal + $deliveryFee, 2);
            $now = now();
            $phone = OrderPlacementService::normalizePhone((string) $data['customer_phone']);
            $email = trim((string) $data['customer_email']);
            $user = User::query()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->first();
            $pickup = $this->settings->pickup();
            $pickupFormatted = $this->settings->pickupFormattedAddress();
            $notes = trim((string) ($data['delivery_notes'] ?? ''));
            $notes = $notes !== '' ? $notes : null;
            $orderNumber = $this->generateOrderNumber();
            $paidUpfront = ($data['payment_mode'] ?? 'unpaid') === 'paid';

            $addressPayload = $method === Order::METHOD_PICKUP
                ? [
                    'name' => trim((string) $data['customer_name']),
                    'phone' => $phone,
                    'email' => $email,
                    'pickup' => true,
                    'store' => $pickup,
                    'building' => $pickup['building'] !== '' ? $pickup['building'] : null,
                    'line1' => $pickup['address'],
                    'line2' => null,
                    'area' => $pickup['area'] !== '' ? $pickup['area'] : null,
                    'city' => $pickup['city'],
                    'postal_code' => null,
                    'formatted' => $pickupFormatted,
                    'notes' => $notes,
                ]
                : [
                    'name' => trim((string) $data['customer_name']),
                    'phone' => $phone,
                    'email' => $email,
                    'pickup' => false,
                    'line1' => trim((string) ($data['address_line1'] ?? '')),
                    'line2' => $this->nullableTrim($data['address_line2'] ?? null),
                    'area' => $this->nullableTrim($data['area'] ?? null),
                    'city' => trim((string) ($data['city'] ?? '')),
                    'postal_code' => $this->nullableTrim($data['postal_code'] ?? null),
                    'formatted' => implode(', ', array_filter([
                        trim((string) ($data['address_line1'] ?? '')),
                        $this->nullableTrim($data['area'] ?? null),
                        trim((string) ($data['city'] ?? '')),
                    ])),
                    'notes' => $notes,
                ];

            $order = Order::query()->create([
                'order_number' => $orderNumber,
                'user_id' => $user?->id,
                'idempotency_key' => 'manual:'.Str::uuid(),
                'status' => Order::STATUS_PENDING_PAYMENT,
                'delivery_method' => $method,
                'customer_name' => trim((string) $data['customer_name']),
                'customer_email' => $email,
                'customer_phone' => $phone,
                'delivery_notes' => $notes,
                'currency' => 'KES',
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'total' => $total,
                'delivery_provider' => 'manual',
                'delivery_address' => $addressPayload,
                'delivery_quote' => [
                    'provider' => 'manual',
                    'provider_label' => 'Manual / phone order',
                    'fee_label' => Kes::format($deliveryFee),
                    'eta_label' => null,
                    'pickup' => $method === Order::METHOD_PICKUP ? $pickup : null,
                ],
                'stock_reserved_until' => $now->copy()->addMinutes(max(1, (int) config('storefront.checkout.reservation_minutes', 30))),
                'placed_at' => $now,
            ]);

            $this->lifecycle->recordPlacement($order, OrderStatusHistory::SOURCE_ADMIN);

            foreach ($lines as $line) {
                /** @var ProductVariant $variant */
                $variant = $line['variant'];
                $quantity = $line['quantity'];
                $affected = ProductVariant::query()
                    ->whereKey($variant->id)
                    ->where('stock', '>=', $quantity)
                    ->update([
                        'stock' => DB::raw('stock - '.(int) $quantity),
                        'updated_at' => $now,
                    ]);

                if ($affected !== 1) {
                    throw ValidationException::withMessages(['items' => "Stock for {$variant->sku} changed while saving the order. Try again."]);
                }

                $variant->refresh();

                $order->items()->create([
                    'product_id' => $variant->product_id,
                    'product_variant_id' => $variant->id,
                    'product_name' => $variant->product->name,
                    'variant_name' => $variant->name,
                    'sku' => $variant->sku,
                    'unit_price' => $line['unit_price'],
                    'quantity' => $quantity,
                    'line_total' => $line['line_total'],
                    'snapshot' => [
                        'manual' => true,
                        'product_slug' => $variant->product->slug,
                        'product_url' => $variant->product->urlPath(),
                    ],
                ]);

                StockMovement::record($variant, -$quantity, 'manual_order', $actor->id, "Manual order {$orderNumber}");
            }

            $payment = null;

            if ($paidUpfront) {
                $payment = $this->createPayment($order, $actor, [
                    'amount' => $total,
                    'channel' => (string) ($data['payment_method'] ?? 'cash'),
                    'reference' => $this->nullableTrim($data['payment_reference'] ?? null),
                    'note' => 'Manual order recorded as paid.',
                ]);

                $this->lifecycle->transition(
                    $order,
                    Order::STATUS_PAID,
                    'manual_status_update',
                    'Manual order recorded as paid.',
                    OrderStatusHistory::SOURCE_ADMIN,
                    $actor->id,
                    ['paid_at' => $now, 'stock_confirmed_at' => $now],
                );
            }

            return ['order' => $order->fresh('items'), 'payment' => $payment];
        });
    }

    /**
     * @param  array{amount: float|int|string, channel: string, reference: ?string, note: ?string}  $data
     */
    public function recordPayment(Order $order, User $actor, array $data): Payment
    {
        return DB::transaction(function () use ($order, $actor, $data): Payment {
            $locked = Order::query()->lockForUpdate()->find($order->id);

            if ($locked === null) {
                throw ValidationException::withMessages(['order' => 'Order not found.']);
            }

            if ($locked->status === Order::STATUS_EXPIRED || $locked->stock_released_at !== null) {
                throw ValidationException::withMessages([
                    'amount' => "Order {$locked->order_number} has expired and its stock was released. Create a new order instead.",
                ]);
            }

            if (! in_array($locked->status, [Order::STATUS_PENDING_PAYMENT, Order::STATUS_PAYMENT_REVIEW], true)) {
                throw ValidationException::withMessages([
                    'amount' => "Order {$locked->order_number} is already {$locked->statusLabel()} — a manual payment can no longer be recorded here.",
                ]);
            }

            if ($locked->status === Order::STATUS_PENDING_PAYMENT && $locked->reservationHasLapsed()) {
                throw ValidationException::withMessages([
                    'amount' => "Order {$locked->order_number}’s stock reservation has lapsed. Run the expiry task or create a new order.",
                ]);
            }

            $amount = round((float) $data['amount'], 2);

            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Payment amount must be greater than zero.']);
            }

            if ($amount > (float) $locked->total + 0.001) {
                throw ValidationException::withMessages([
                    'amount' => 'Payment amount cannot exceed the order total of '.Kes::format($locked->total).'.',
                ]);
            }

            $now = now();
            $payment = $this->createPayment($locked, $actor, [
                'amount' => $amount,
                'channel' => (string) $data['channel'],
                'reference' => $this->nullableTrim($data['reference'] ?? null),
                'note' => $this->nullableTrim($data['note'] ?? null),
                'paid_at' => $now,
            ]);

            $this->lifecycle->transition(
                $locked,
                Order::STATUS_PAID,
                $locked->status === Order::STATUS_PAYMENT_REVIEW ? 'payment_confirmed' : 'manual_status_update',
                'Manual payment recorded by '.$actor->name.' ('.$payment->reference.').',
                OrderStatusHistory::SOURCE_ADMIN,
                $actor->id,
                ['paid_at' => $now, 'stock_confirmed_at' => $locked->stock_confirmed_at ?? $now],
            );

            return $payment;
        });
    }

    public function linkCustomer(Order $order, string $email): User
    {
        $normalized = mb_strtolower(trim($email));
        $user = User::query()->whereRaw('lower(email) = ?', [$normalized])->first();

        if ($user === null) {
            throw ValidationException::withMessages([
                'email' => "No registered account uses {$email}. Ask the customer to register with that email first.",
            ]);
        }

        if ($order->user_id !== null && (int) $order->user_id !== (int) $user->id) {
            throw ValidationException::withMessages([
                'email' => "Order {$order->order_number} is already linked to another account.",
            ]);
        }

        $order->forceFill(['user_id' => $user->id])->save();

        return $user;
    }

    /**
     * @param  array{amount: float|int|string, channel: string, reference: ?string, note: ?string, paid_at?: \CarbonInterface}  $data
     */
    private function createPayment(Order $order, User $actor, array $data): Payment
    {
        $reference = $data['reference'] ?? null;

        if ($reference === null || $reference === '') {
            $reference = $this->generatePaymentReference();
        } elseif (Payment::query()->where('reference', $reference)->exists()) {
            throw ValidationException::withMessages(['payment_reference' => "Payment reference {$reference} is already in use."]);
        }

        return Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'manual',
            'reference' => $reference,
            'amount' => round((float) $data['amount'], 2),
            'currency' => $order->currency,
            'status' => Payment::STATUS_SUCCESSFUL,
            'channel' => $data['channel'],
            'provider_transaction_id' => $data['reference'] ?: null,
            'gateway_response' => trim('Recorded by '.$actor->name.($data['note'] ? ' · '.$data['note'] : '')),
            'gateway_payload' => ['recorded_by' => $actor->id, 'method' => 'manual'],
            'paid_at' => $data['paid_at'] ?? now(),
        ]);
    }

    private function generateOrderNumber(): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $candidate = 'VC-'.now()->format('ymd').'-'.strtoupper(Str::random(6));

            if (! Order::query()->where('order_number', $candidate)->exists()) {
                return $candidate;
            }
        }

        return 'VC-'.now()->format('ymd').'-'.strtoupper(Str::random(10));
    }

    private function generatePaymentReference(): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $candidate = 'MAN-'.now()->format('ymd').'-'.strtoupper(Str::random(6));

            if (! Payment::query()->where('reference', $candidate)->exists()) {
                return $candidate;
            }
        }

        return 'MAN-'.strtoupper(Str::random(16));
    }

    private function nullableTrim(mixed $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
