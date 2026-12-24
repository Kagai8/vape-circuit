<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\User;
use App\Services\Checkout\OrderReservationService;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Settings\StoreSettings;
use App\Support\Kes;
use App\Support\TablePagination;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderReservationService $reservations,
        private readonly PaymentGatewayManager $gateways,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $orders = $user->orders()
            ->with('latestPayment')
            ->withCount('items')
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->paginate(TablePagination::resolve($request, 10))
            ->withQueryString()
            ->through(fn (Order $order): array => [
                'order_number' => $order->order_number,
                'url' => route('account.orders.show', ['order' => $order->order_number]),
                'invoice_url' => route('account.orders.invoice', ['order' => $order->order_number]),
                'status' => $order->status,
                'status_label' => $order->statusLabel(),
                'items_count' => (int) ($order->items_count ?? 0),
                'total_label' => Kes::format($order->total),
                'placed_at_label' => $order->placed_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'payment' => $order->latestPayment !== null ? [
                    'status' => $order->latestPayment->status,
                    'status_label' => $order->latestPayment->statusLabel(),
                    'reference' => $order->latestPayment->reference,
                ] : null,
            ]);

        return Inertia::render('account/orders/index', [
            'orders' => $orders,
        ]);
    }

    public function show(Request $request, Order $order): Response
    {
        $this->authorizeOwner($request, $order);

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

        $order->load([
            'items',
            'payments',
            'statusHistory',
        ]);

        $latestPayment = $order->latestPayment()->first();
        $paymentsEnabled = $this->gateways->available();
        $payUrl = null;

        if ($order->status === Order::STATUS_PENDING_PAYMENT && $order->isOnlinePayment() && $paymentsEnabled && ! $order->reservationHasLapsed()) {
            $payUrl = route('orders.pay', ['order' => $order->order_number]);
        }

        $quote = is_array($order->delivery_quote) ? $order->delivery_quote : [];
        $address = is_array($order->delivery_address) ? $order->delivery_address : null;

        return Inertia::render('account/orders/show', [
            'order' => [
                'order_number' => $order->order_number,
                'status' => $order->status,
                'status_label' => $order->statusLabel(),
                'delivery_method' => $order->deliveryMethod(),
                'is_pickup' => $order->isPickup(),
                'payment_method' => $order->payment_method,
                'payment_method_label' => $order->paymentMethodLabel(),
                'is_cod' => $order->isCod(),
                'placed_at_label' => $this->dateLabel($order->placed_at),
                'paid_at_label' => $this->dateLabel($order->paid_at),
                'dispatched_at_label' => $this->dateLabel($order->dispatched_at),
                'delivered_at_label' => $this->dateLabel($order->delivered_at),
                'cancelled_at_label' => $this->dateLabel($order->cancelled_at),
                'refunded_at_label' => $this->dateLabel($order->refunded_at),
                'customer' => [
                    'name' => $order->customer_name,
                    'email' => $order->customer_email,
                    'phone' => $order->customer_phone,
                ],
                'address' => $address,
                'notes' => $order->delivery_notes,
                'fulfilment' => [
                    'courier_name' => $order->courier_name,
                    'tracking_reference' => $order->tracking_reference,
                    'delivered_to' => $order->delivered_to,
                ],
                'items' => $order->items->map(fn (OrderItem $item): array => [
                    'id' => $item->id,
                    'product_name' => $item->product_name,
                    'variant_name' => $item->variant_name,
                    'sku' => $item->sku,
                    'product_url' => $item->snapshot['product_url'] ?? null,
                    'image' => $item->snapshot['image'] ?? null,
                    'quantity' => (int) $item->quantity,
                    'unit_price_label' => Kes::format($item->unit_price),
                    'line_total_label' => Kes::format($item->line_total),
                ])->values()->all(),
                'subtotal_label' => Kes::format($order->subtotal),
                'delivery_fee_label' => Kes::format($order->delivery_fee),
                'total_label' => Kes::format($order->total),
                'currency' => $order->currency,
                'delivery' => [
                    'provider_label' => $quote['provider_label'] ?? null,
                    'eta_label' => $quote['eta_label'] ?? null,
                    'quote_id' => $quote['quote_id'] ?? $order->delivery_quote_id,
                    'fee_label' => $quote['fee_label'] ?? Kes::format($order->delivery_fee),
                    'pickup' => is_array($quote['pickup'] ?? null) ? $quote['pickup'] : null,
                ],
                'payment' => [
                    'status' => $latestPayment?->status,
                    'status_label' => $latestPayment?->statusLabel(),
                    'reference' => $latestPayment?->reference,
                    'method' => $latestPayment?->methodLabel(),
                    'method_label' => $order->paymentMethodLabel(),
                    'provider_label' => $order->isCod()
                        ? 'Pay on delivery'
                        : $this->gateways->providerLabel($latestPayment?->provider),
                    'amount_label' => Kes::format($latestPayment?->amount ?? $order->total),
                    'refunded_amount_label' => $latestPayment !== null && (float) $latestPayment->refunded_amount > 0
                        ? Kes::format($latestPayment->refunded_amount)
                        : null,
                    'refund_reference' => $latestPayment?->refund_reference,
                    'paid_at_label' => $this->dateLabel($latestPayment?->paid_at),
                    'payable' => $payUrl !== null,
                    'pay_url' => $payUrl,
                    'message' => $this->statusMessage($order, $latestPayment),
                ],
                'history' => $order->statusHistory->map(fn (OrderStatusHistory $entry): array => [
                    'id' => $entry->id,
                    'from_label' => $entry->from_status ? Order::statusLabelFor($entry->from_status) : null,
                    'to_status' => $entry->to_status,
                    'to_label' => Order::statusLabelFor($entry->to_status),
                    'reason_label' => $entry->reasonLabel(),
                    'note' => $entry->note,
                    'created_at_label' => $this->dateLabel($entry->created_at),
                ])->values()->all(),
                'invoice_url' => route('account.orders.invoice', ['order' => $order->order_number]),
            ],
        ]);
    }

    public function invoice(Request $request, Order $order): HttpResponse
    {
        $this->authorizeOwner($request, $order);

        $order->load([
            'items',
            'payments',
        ]);

        $latestPayment = $order->latestPayment()->first();
        $quote = is_array($order->delivery_quote) ? $order->delivery_quote : [];
        $address = is_array($order->delivery_address) ? $order->delivery_address : [];

        return response()->view('account.invoice', [
            'order' => $order,
            'address' => $address,
            'quote' => $quote,
            'payment' => $latestPayment,
            'paymentProviderLabel' => $this->gateways->providerLabel($latestPayment?->provider),
            'placedAt' => $this->dateLabel($order->placed_at),
            'paidAt' => $this->dateLabel($order->paid_at),
            'dispatchedAt' => $this->dateLabel($order->dispatched_at),
            'deliveredAt' => $this->dateLabel($order->delivered_at),
            'cancelledAt' => $this->dateLabel($order->cancelled_at),
            'refundedAt' => $this->dateLabel($order->refunded_at),
            'contactEmail' => app(StoreSettings::class)->contact()['email'],
        ]);
    }

    private function authorizeOwner(Request $request, Order $order): void
    {
        $user = $request->user();

        if ($user === null || $order->user_id === null || (int) $order->user_id !== (int) $user->id) {
            abort(403);
        }
    }

    private function dateLabel(?\DateTimeInterface $value): ?string
    {
        return $value?->timezone(config('app.timezone'))->format('j M Y, g:ia');
    }

    private function statusMessage(Order $order, ?Payment $payment): string
    {
        return match ($order->status) {
            Order::STATUS_PENDING_PAYMENT => $order->isPickup()
                ? 'Pay securely online to confirm your order before your reservation expires. You will collect it at the store.'
                : 'Pay securely online to confirm your order before your reservation expires.',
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
