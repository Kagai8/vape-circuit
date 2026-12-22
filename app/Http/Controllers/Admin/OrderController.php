<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Services\Checkout\OrderStateMachine;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\PaymentService;
use App\Support\Kes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly PaymentGatewayManager $gateways,
        private readonly OrderStateMachine $states,
    ) {}

    public function index(Request $request): Response
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => (string) $request->query('status', ''),
        ];

        $query = Order::query()
            ->with('latestPayment')
            ->withCount('items');

        if ($filters['q'] !== '') {
            $needle = '%'.$filters['q'].'%';
            $query->where(function ($inner) use ($needle): void {
                $inner->where('order_number', 'ilike', $needle)
                    ->orWhere('customer_name', 'ilike', $needle)
                    ->orWhere('customer_email', 'ilike', $needle)
                    ->orWhere('customer_phone', 'ilike', $needle);
            });
        }

        if (in_array($filters['status'], Order::statusOptions(), true)) {
            $query->where('status', $filters['status']);
        } else {
            $filters['status'] = '';
        }

        $orders = $query
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Order $order): array => [
                'order_number' => $order->order_number,
                'url' => route('admin.orders.show', ['order' => $order->order_number]),
                'customer_name' => $order->customer_name,
                'customer_email' => $order->customer_email,
                'customer_phone' => $order->customer_phone,
                'status' => $order->status,
                'status_label' => $order->statusLabel(),
                'total' => (float) $order->total,
                'total_label' => Kes::format($order->total),
                'items_count' => (int) ($order->items_count ?? 0),
                'placed_at_label' => $order->placed_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'payment' => $order->latestPayment !== null ? [
                    'status' => $order->latestPayment->status,
                    'status_label' => $order->latestPayment->statusLabel(),
                    'reference' => $order->latestPayment->reference,
                    'method' => $order->latestPayment->methodLabel(),
                    'provider_label' => $this->gateways->providerLabel($order->latestPayment->provider),
                ] : null,
            ]);

        return Inertia::render('admin/orders/index', [
            'orders' => $orders,
            'filters' => $filters,
            'statuses' => collect(Order::statusOptions())
                ->map(fn (string $status): array => [
                    'value' => $status,
                    'label' => Order::statusLabelFor($status),
                ])
                ->all(),
        ]);
    }

    public function show(Order $order): Response
    {
        $order->load([
            'items',
            'payments.refundedBy',
            'statusHistory.user',
        ]);

        $latestPayment = $order->payments->first();
        $manualTargets = collect($this->states->manualTargets($order->status))
            ->map(fn (string $status): array => [
                'value' => $status,
                'label' => Order::statusLabelFor($status),
            ])
            ->all();

        $refundablePayment = $order->payments->first(fn (Payment $payment): bool => in_array($payment->status, [
            Payment::STATUS_SUCCESSFUL,
            Payment::STATUS_PARTIALLY_REFUNDED,
        ], true) && $payment->refundableAmount() > 0);

        return Inertia::render('admin/orders/show', [
            'order' => [
                'order_number' => $order->order_number,
                'status' => $order->status,
                'status_label' => $order->statusLabel(),
                'customer' => [
                    'name' => $order->customer_name,
                    'email' => $order->customer_email,
                    'phone' => $order->customer_phone,
                ],
                'address' => $order->delivery_address,
                'notes' => $order->delivery_notes,
                'placed_at_label' => $order->placed_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'paid_at_label' => $order->paid_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'stock_reserved_until' => $order->stock_reserved_until?->toIso8601String(),
                'stock_reserved_until_label' => $order->stock_reserved_until
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'stock_released_label' => $order->stock_released_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'stock_confirmed_label' => $order->stock_confirmed_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'cancelled_at_label' => $order->cancelled_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'refunded_at_label' => $order->refunded_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'items' => $order->items->map(fn (OrderItem $item): array => [
                    'id' => $item->id,
                    'product_name' => $item->product_name,
                    'variant_name' => $item->variant_name,
                    'sku' => $item->sku,
                    'quantity' => (int) $item->quantity,
                    'unit_price_label' => Kes::format($item->unit_price),
                    'line_total_label' => Kes::format($item->line_total),
                ])->values()->all(),
                'subtotal_label' => Kes::format($order->subtotal),
                'delivery_fee_label' => Kes::format($order->delivery_fee),
                'total_label' => Kes::format($order->total),
                'delivery' => [
                    'provider_label' => $order->delivery_quote['provider_label'] ?? null,
                    'eta_label' => $order->delivery_quote['eta_label'] ?? null,
                ],
                'payment' => $latestPayment !== null ? [
                    'status' => $latestPayment->status,
                    'status_label' => $latestPayment->statusLabel(),
                    'reference' => $latestPayment->reference,
                    'method' => $latestPayment->methodLabel(),
                    'provider_label' => $this->gateways->providerLabel($latestPayment->provider),
                    'amount_label' => Kes::format($latestPayment->amount),
                    'refunded_amount_label' => (float) $latestPayment->refunded_amount > 0
                        ? Kes::format($latestPayment->refunded_amount)
                        : null,
                    'refundable_amount' => $latestPayment->refundableAmount(),
                    'refundable_amount_label' => Kes::format($latestPayment->refundableAmount()),
                    'gateway_response' => $latestPayment->failure_reason
                        ?? $latestPayment->review_reason
                        ?? $latestPayment->gateway_response,
                ] : null,
                'payments' => $order->payments->map(fn (Payment $payment): array => [
                    'id' => $payment->id,
                    'provider_label' => $this->gateways->providerLabel($payment->provider),
                    'reference' => $payment->reference,
                    'amount_label' => Kes::format($payment->amount),
                    'refunded_amount_label' => (float) $payment->refunded_amount > 0
                        ? Kes::format($payment->refunded_amount)
                        : null,
                    'status' => $payment->status,
                    'status_label' => $payment->statusLabel(),
                    'method' => $payment->methodLabel(),
                    'channel' => $payment->channel,
                    'provider_transaction_id' => $payment->provider_transaction_id,
                    'gateway_response' => $payment->failure_reason
                        ?? $payment->review_reason
                        ?? $payment->gateway_response,
                    'failure_reason' => $payment->failure_reason,
                    'review_reason' => $payment->review_reason,
                    'paid_at_label' => $payment->paid_at
                        ?->timezone(config('app.timezone'))
                        ->format('j M Y, g:ia'),
                    'created_at_label' => $payment->created_at
                        ?->timezone(config('app.timezone'))
                        ->format('j M Y, g:ia'),
                    'refunded_at_label' => $payment->refunded_at
                        ?->timezone(config('app.timezone'))
                        ->format('j M Y, g:ia'),
                    'refund_reference' => $payment->refund_reference,
                    'refund_note' => $payment->refund_note,
                    'refunded_by_name' => $payment->refundedBy?->name,
                ])->values()->all(),
                'history' => $order->statusHistory->map(fn (OrderStatusHistory $entry): array => [
                    'id' => $entry->id,
                    'from_label' => $entry->from_status ? Order::statusLabelFor($entry->from_status) : null,
                    'to_label' => Order::statusLabelFor($entry->to_status),
                    'reason' => $entry->reason,
                    'reason_label' => $entry->reasonLabel(),
                    'note' => $entry->note,
                    'source' => $entry->source,
                    'user_name' => $entry->user?->name,
                    'created_at_label' => $entry->created_at
                        ?->timezone(config('app.timezone'))
                        ->format('j M Y, g:ia'),
                ])->values()->all(),
            ],
            'actions' => [
                'manual_targets' => $manualTargets,
                'can_cancel' => in_array(Order::STATUS_CANCELLED, $this->states->manualTargets($order->status), true),
                'can_refund' => $refundablePayment !== null,
                'refundable_amount' => $refundablePayment?->refundableAmount() ?? 0,
                'refundable_amount_label' => Kes::format($refundablePayment?->refundableAmount() ?? 0),
            ],
        ]);
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $previousStatus = $order->status;

        try {
            $updated = $this->payments->cancel($order, $request->user(), $validated['note'] ?? null);
        } catch (ValidationException $exception) {
            return back()->with('error', collect($exception->errors())->flatten()->first() ?? 'Order could not be cancelled.');
        }

        $message = "Order {$updated->order_number} cancelled (was ".Order::statusLabelFor($previousStatus).').';

        if ($updated->stock_released_at !== null) {
            $message .= ' Any reserved stock was restored.';
        }

        return redirect()
            ->route('admin.orders.show', ['order' => $updated->order_number])
            ->with('success', $message);
    }

    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $previousLabel = $order->statusLabel();

        try {
            $updated = $this->payments->updateStatus(
                $order,
                $validated['status'],
                $request->user(),
                $validated['note'] ?? null,
            );
        } catch (ValidationException $exception) {
            return back()->with('error', collect($exception->errors())->flatten()->first() ?? 'Order status could not be updated.');
        }

        return redirect()
            ->route('admin.orders.show', ['order' => $updated->order_number])
            ->with('success', "Order {$updated->order_number} moved from {$previousLabel} to {$updated->statusLabel()}.");
    }

    public function refund(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'reference' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $payment = $this->payments->refund(
                $order,
                $request->user(),
                (float) $validated['amount'],
                $validated['reference'],
                $validated['note'] ?? null,
            );
        } catch (ValidationException $exception) {
            return back()->with('error', collect($exception->errors())->flatten()->first() ?? 'Refund could not be recorded.');
        }

        return redirect()
            ->route('admin.orders.show', ['order' => $order->order_number])
            ->with('success', 'Refund of '.Kes::format($validated['amount'])." recorded for order {$order->order_number} (ref {$validated['reference']} · payment {$payment->reference}).");
    }
}
