<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Services\Checkout\OrderReservationService;
use App\Services\Payments\PaymentGatewayManager;
use App\Support\Kes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderReservationService $reservations,
        private readonly PaymentGatewayManager $gateways,
    ) {}

    public function show(Request $request, Order $order): Response
    {
        $user = $request->user();
        $isOwner = $user !== null
            && $order->user_id !== null
            && (int) $order->user_id === (int) $user->id;

        if (! $isOwner && ! $request->hasValidSignature()) {
            abort(403);
        }

        if ($order->status === Order::STATUS_PENDING_PAYMENT && $order->reservationHasLapsed()) {
            $this->reservations->expireOrder(
                $order,
                'reservation_expired',
                OrderStatusHistory::SOURCE_SYSTEM,
                null,
                'Reservation lapsed before payment was completed.',
            );
            $order->refresh();
        }

        $order->loadMissing('items');

        $latestPayment = $order->latestPayment()->first();
        $paymentsEnabled = $this->gateways->available();
        $returnState = $request->query('payment');

        if (! in_array($returnState, ['verifying', 'pending', 'success', 'failed', 'review'], true)) {
            $returnState = null;
        }

        $linkDays = max(1, (int) config('storefront.checkout.guest_link_days', 30));

        $payUrl = null;

        if ($order->status === Order::STATUS_PENDING_PAYMENT && $order->isOnlinePayment() && $paymentsEnabled && ! $order->reservationHasLapsed()) {
            $payUrl = $isOwner
                ? route('orders.pay', ['order' => $order->order_number])
                : URL::temporarySignedRoute(
                    'orders.pay',
                    now()->addDays($linkDays),
                    ['order' => $order->order_number],
                );
        }

        return Inertia::render('OrderConfirmation', [
            'analytics' => [
                'purchase' => $order->paymentConfirmed() ? $this->purchasePayload($order->loadMissing('items')) : null,
            ],
            'order' => [
                'order_number' => $order->order_number,
                'status' => $order->status,
                'status_label' => $order->statusLabel(),
                'delivery_method' => $order->deliveryMethod(),
                'is_pickup' => $order->isPickup(),
                'payment_method' => $order->payment_method,
                'payment_method_label' => $order->paymentMethodLabel(),
                'is_cod' => $order->isCod(),
                'placed_at' => $order->placed_at?->toIso8601String(),
                'placed_at_label' => $order->placed_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'customer' => [
                    'name' => $order->customer_name,
                    'email' => $order->customer_email,
                    'phone' => $order->customer_phone,
                ],
                'address' => $order->delivery_address,
                'notes' => $order->delivery_notes,
                'items' => $order->items->map(fn (OrderItem $item): array => [
                    'id' => $item->id,
                    'product_name' => $item->product_name,
                    'variant_name' => $item->variant_name,
                    'sku' => $item->sku,
                    'product_url' => $item->snapshot['product_url'] ?? null,
                    'image' => $item->snapshot['image'] ?? null,
                    'unit_price' => (float) $item->unit_price,
                    'unit_price_label' => Kes::format($item->unit_price),
                    'quantity' => (int) $item->quantity,
                    'line_total' => (float) $item->line_total,
                    'line_total_label' => Kes::format($item->line_total),
                ])->values()->all(),
                'subtotal' => (float) $order->subtotal,
                'subtotal_label' => Kes::format($order->subtotal),
                'delivery_fee' => (float) $order->delivery_fee,
                'delivery_fee_label' => Kes::format($order->delivery_fee),
                'total' => (float) $order->total,
                'total_label' => Kes::format($order->total),
                'currency' => $order->currency,
                'delivery' => [
                    'provider_label' => $order->delivery_quote['provider_label'] ?? null,
                    'eta_label' => $order->delivery_quote['eta_label'] ?? null,
                    'quote_expires_at' => $order->delivery_quote_expires_at?->toIso8601String(),
                    'pickup' => is_array($order->delivery_quote['pickup'] ?? null)
                        ? $order->delivery_quote['pickup']
                        : ($order->delivery_address['store'] ?? null),
                ],
                'stock_reserved_until' => $order->stock_reserved_until?->toIso8601String(),
                'stock_reserved_until_label' => $order->stock_reserved_until
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'payment' => [
                    'status' => $latestPayment?->status,
                    'status_label' => $latestPayment?->statusLabel(),
                    'reference' => $latestPayment?->reference,
                    'method' => $latestPayment?->methodLabel(),
                    'method_label' => $order->paymentMethodLabel(),
                    'provider' => $latestPayment?->provider,
                    'provider_label' => $order->isCod()
                        ? 'Pay on delivery'
                        : ($latestPayment
                            ? $this->gateways->providerLabel($latestPayment->provider)
                            : $this->gateways->providerLabel()),
                    'gateway_response' => $latestPayment?->failure_reason
                        ?? $latestPayment?->review_reason
                        ?? $latestPayment?->gateway_response,
                    'paid_at_label' => $latestPayment?->paid_at
                        ?->timezone(config('app.timezone'))
                        ->format('j M Y, g:ia'),
                    'amount_label' => Kes::format($latestPayment?->amount ?? $order->total),
                    'refunded_amount_label' => $latestPayment !== null && (float) $latestPayment->refunded_amount > 0
                        ? Kes::format($latestPayment->refunded_amount)
                        : null,
                    'refund_reference' => $latestPayment?->refund_reference,
                    'payable' => $payUrl !== null,
                    'pay_url' => $payUrl,
                    'payments_enabled' => $paymentsEnabled,
                    'return_state' => $returnState,
                    'message' => $this->paymentMessage($order, $latestPayment, $paymentsEnabled, $returnState),
                ],
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function purchasePayload(Order $order): array
    {
        return [
            'transaction_id' => $order->order_number,
            'value' => (float) $order->total,
            'shipping' => (float) $order->delivery_fee,
            'currency' => strtoupper((string) ($order->currency ?: 'KES')),
            'items' => $order->items->map(fn (OrderItem $item): array => [
                'item_id' => (string) ($item->sku ?: $item->id),
                'item_name' => (string) $item->product_name,
                'item_variant' => $item->variant_name ? (string) $item->variant_name : null,
                'price' => (float) $item->unit_price,
                'quantity' => (int) $item->quantity,
            ])->values()->all(),
        ];
    }

    private function paymentMessage(Order $order, ?Payment $payment, bool $paymentsEnabled, ?string $returnState): string
    {
        return match ($order->status) {
            Order::STATUS_PENDING_PAYMENT => match (true) {
                ! $paymentsEnabled => 'Online payment is not available right now. Please check back shortly.',
                $returnState === 'verifying' => 'We are verifying your payment with the provider. You can check again in a moment.',
                $returnState === 'pending' => 'Your payment has not been confirmed by the provider yet. Check again in a moment.',
                $returnState === 'failed' => 'Your payment was not completed and no money was taken. You can try again before your reservation expires.',
                default => 'Pay securely online to confirm your order before your reservation expires.',
            },
            Order::STATUS_PAYMENT_REVIEW => 'We received a payment for this order but it needs a quick manual check before we can confirm it. Our team will review it and email you.',
            Order::STATUS_PAID => $payment !== null && $payment->paid_at !== null
                ? 'Payment of '.Kes::format($payment->amount).' confirmed on '.$payment->paid_at->timezone(config('app.timezone'))->format('j M Y, g:ia').'. We are preparing your order.'
                : 'Your payment is confirmed. We are preparing your order.',
            Order::STATUS_PROCESSING => $order->isCod()
                ? ($order->isPickup()
                    ? 'Your order is confirmed. Pay '.Kes::format($order->total).' in cash when you collect it at the store.'
                    : 'Your order is confirmed. Pay '.Kes::format($order->total).' in cash when your order is delivered.')
                : ($order->isPickup()
                    ? 'We are preparing your order for pickup at the store.'
                    : 'We are preparing your order for dispatch.'),
            Order::STATUS_DISPATCHED => $order->isPickup()
                ? 'Your order is ready for pickup at the store.'
                : ($order->courier_name
                    ? 'Your order is on its way with '.$order->courier_name.'.'
                    : 'Your order is on its way.'),
            Order::STATUS_DELIVERED => $order->isPickup()
                ? ($order->delivered_to
                    ? 'Collected by '.$order->delivered_to.'.'
                    : 'Your order has been collected.')
                : ($order->delivered_to
                    ? 'Delivered and signed for by '.$order->delivered_to.'.'
                    : 'Your order has been delivered.'),
            Order::STATUS_EXPIRED => 'The reservation window ended before payment was completed, so the held stock was released.',
            Order::STATUS_CANCELLED => 'This order was cancelled.',
            Order::STATUS_REFUNDED => $payment !== null && (float) $payment->refunded_amount > 0
                ? 'A refund of '.Kes::format($payment->refunded_amount).' has been recorded for this order.'
                : 'This order has been refunded.',
            default => 'Order status: '.$order->statusLabel(),
        };
    }
}
