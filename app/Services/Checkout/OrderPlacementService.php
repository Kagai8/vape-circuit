<?php

namespace App\Services\Checkout;

use App\Models\Cart;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Customers\CustomerService;
use App\Services\Delivery\DeliveryQuote;
use App\Services\Delivery\DeliveryQuoteRequest;
use App\Services\Settings\StoreSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderPlacementService
{
    public function __construct(
        private readonly StoreSettings $settings,
        private readonly OrderLifecycleService $lifecycle,
        private readonly CustomerService $customers,
    ) {}

    /**
     * @param  array{customer_name: string, customer_email: string, customer_phone: string, delivery_notes: ?string}  $customer
     *
     * @throws ValidationException
     */
    public function place(
        Cart $cart,
        array $customer,
        ?DeliveryQuoteRequest $address,
        DeliveryQuote $quote,
        ?User $user,
        string $idempotencyKey,
        string $deliveryMethod = Order::METHOD_DELIVERY,
        ?string $paymentMethod = null,
    ): Order {
        $deliveryMethod = $deliveryMethod === Order::METHOD_PICKUP
            ? Order::METHOD_PICKUP
            : Order::METHOD_DELIVERY;

        $paymentMethod = in_array($paymentMethod, [
            Order::PAYMENT_MPESA,
            Order::PAYMENT_CARD,
            Order::PAYMENT_COD,
        ], true) ? $paymentMethod : null;

        if ($deliveryMethod === Order::METHOD_DELIVERY && $address === null) {
            throw ValidationException::withMessages([
                'address_line1' => 'Enter the delivery address for this order.',
            ]);
        }

        if ($paymentMethod === Order::PAYMENT_COD && ! $this->settings->codEnabled()) {
            throw ValidationException::withMessages([
                'payment_method' => 'Cash on delivery is not available right now. Please choose another payment method.',
            ]);
        }

        return DB::transaction(function () use ($cart, $customer, $address, $quote, $user, $idempotencyKey, $deliveryMethod, $paymentMethod): Order {
            // Serialize submissions for the same cart so a double-click cannot
            // create two orders or decrement stock twice.
            $lockedCart = Cart::query()->lockForUpdate()->find($cart->id);

            if ($lockedCart === null) {
                throw ValidationException::withMessages(['cart' => 'Your cart is empty.']);
            }

            $existing = Order::query()->where('idempotency_key', $idempotencyKey)->first();

            if ($existing !== null) {
                return $existing->load('items');
            }

            $items = $lockedCart->items()->with('variant.product.images')->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['cart' => 'Your cart is empty.']);
            }

            $productIds = $items->map(fn ($item): ?int => $item->variant?->product_id)->filter()->unique()->values();
            $visibleIds = Product::query()->visible()->whereIn('id', $productIds)->pluck('id')->all();

            $lines = [];
            $subtotal = 0.0;

            foreach ($items as $item) {
                $variant = $item->variant;
                $product = $variant?->product;

                if (
                    $variant === null
                    || $product === null
                    || ! $variant->is_active
                    || ! in_array($product->id, $visibleIds, true)
                ) {
                    throw ValidationException::withMessages([
                        'cart' => 'Some items in your cart are no longer available. Please review your cart.',
                    ]);
                }

                $quantity = (int) $item->quantity;
                $stock = (int) $variant->stock;

                if ($quantity < 1 || $quantity > $stock) {
                    throw ValidationException::withMessages([
                        'cart' => $stock <= 0
                            ? "{$product->name} is out of stock. Please review your cart."
                            : "Only {$stock} of {$product->name} left in stock. Please review your cart.",
                    ]);
                }

                $unitPrice = (float) $variant->price;
                $lineTotal = round($unitPrice * $quantity, 2);
                $subtotal += $lineTotal;

                $lines[] = [
                    'variant' => $variant,
                    'product' => $product,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                ];
            }

            $subtotal = round($subtotal, 2);
            $deliveryFee = $deliveryMethod === Order::METHOD_PICKUP ? 0.0 : round($quote->fee, 2);
            $total = round($subtotal + $deliveryFee, 2);
            $orderNumber = $this->generateOrderNumber();
            $now = now();
            $phone = self::normalizePhone($customer['customer_phone']);
            $notes = isset($customer['delivery_notes']) && trim((string) $customer['delivery_notes']) !== ''
                ? trim((string) $customer['delivery_notes'])
                : null;
            $pickup = $this->settings->pickup();
            $pickupFormatted = $this->settings->pickupFormattedAddress();
            $isCod = $paymentMethod === Order::PAYMENT_COD;
            $customerRecord = $this->customers->forOrder([
                'name' => $customer['customer_name'] ?? null,
                'email' => $customer['customer_email'] ?? null,
                'phone' => $customer['customer_phone'] ?? null,
            ], $user);

            $addressPayload = $deliveryMethod === Order::METHOD_PICKUP
                ? [
                    'name' => $customer['customer_name'],
                    'phone' => $phone,
                    'email' => $customer['customer_email'],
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
                    'name' => $customer['customer_name'],
                    'phone' => $phone,
                    'email' => $customer['customer_email'],
                    'pickup' => false,
                    ...$address->toArray(),
                    'formatted' => $address->formatted(),
                    'notes' => $notes,
                ];

            $order = Order::query()->create([
                'order_number' => $orderNumber,
                'user_id' => $user?->id,
                'customer_id' => $customerRecord->id,
                'idempotency_key' => $idempotencyKey,
                'status' => $isCod ? Order::STATUS_PROCESSING : Order::STATUS_PENDING_PAYMENT,
                'delivery_method' => $deliveryMethod,
                'payment_method' => $paymentMethod,
                'customer_name' => $customer['customer_name'],
                'customer_email' => $customer['customer_email'],
                'customer_phone' => $phone,
                'delivery_notes' => $notes,
                'currency' => $quote->currency,
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'total' => $total,
                'delivery_provider' => $quote->provider,
                'delivery_quote_id' => $quote->quoteId,
                'delivery_eta_min' => $quote->etaMinMinutes,
                'delivery_eta_max' => $quote->etaMaxMinutes,
                'delivery_quote_expires_at' => $quote->expiresAt,
                'delivery_address' => $addressPayload,
                'delivery_quote' => [
                    ...$quote->toArray(),
                    'pickup' => $pickup,
                ],
                'stock_reserved_until' => $isCod
                    ? null
                    : $now->copy()->addMinutes(max(1, (int) config('storefront.checkout.reservation_minutes', 30))),
                'stock_confirmed_at' => $isCod ? $now : null,
                'placed_at' => $now,
            ]);

            $this->lifecycle->recordPlacement($order, status: $isCod ? Order::STATUS_PROCESSING : Order::STATUS_PENDING_PAYMENT);

            if ($isCod) {
                Payment::query()->create([
                    'order_id' => $order->id,
                    'provider' => 'cod',
                    'reference' => 'COD-'.$orderNumber,
                    'amount' => $order->total,
                    'currency' => $order->currency,
                    'status' => Payment::STATUS_PENDING,
                    'channel' => 'cash_on_delivery',
                    'gateway_payload' => ['method' => 'cod'],
                ]);
            }

            foreach ($lines as $line) {
                $variant = $line['variant'];
                $quantity = $line['quantity'];

                // Conditional atomic decrement: if another transaction already
                // claimed the stock this updates zero rows and the whole order
                // rolls back, so stock can never be oversold.
                $affected = ProductVariant::query()
                    ->whereKey($variant->id)
                    ->where('is_active', true)
                    ->where('stock', '>=', $quantity)
                    ->update([
                        'stock' => DB::raw('stock - '.(int) $quantity),
                        'updated_at' => $now,
                    ]);

                if ($affected !== 1) {
                    $variant->refresh();
                    $stock = (int) $variant->stock;

                    throw ValidationException::withMessages([
                        'cart' => $stock <= 0
                            ? "{$line['product']->name} just went out of stock. Please review your cart."
                            : "Only {$stock} of {$line['product']->name} left in stock. Please review your cart.",
                    ]);
                }

                $variant->refresh();

                $order->items()->create([
                    'product_id' => $line['product']->id,
                    'product_variant_id' => $variant->id,
                    'product_name' => $line['product']->name,
                    'variant_name' => $variant->name,
                    'sku' => $variant->sku,
                    'unit_price' => $line['unit_price'],
                    'quantity' => $quantity,
                    'line_total' => $line['line_total'],
                    'snapshot' => [
                        'product_slug' => $line['product']->slug,
                        'product_url' => $line['product']->urlPath(),
                        'image' => $line['product']->images->first()?->payload(),
                    ],
                ]);

                StockMovement::record(
                    $variant,
                    -$quantity,
                    'order',
                    $user?->id,
                    "Order {$orderNumber}",
                );
            }

            $lockedCart->items()->delete();

            return $order->load('items');
        });
    }

    public static function normalizePhone(string $phone): string
    {
        $digits = (string) preg_replace('/[^0-9]/', '', $phone);

        if (str_starts_with($digits, '0')) {
            $digits = '254'.substr($digits, 1);
        } elseif (strlen($digits) === 9) {
            $digits = '254'.$digits;
        }

        return '+'.$digits;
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
}
