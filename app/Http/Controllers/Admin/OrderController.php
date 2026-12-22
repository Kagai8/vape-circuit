<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Services\Checkout\OrderStateMachine;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\PaymentService;
use App\Support\Kes;
use Carbon\CarbonImmutable;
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
            'payment_status' => (string) $request->query('payment_status', ''),
        ];

        $paymentStatuses = [
            'none' => 'No payment yet',
            Payment::STATUS_PENDING => 'Pending',
            Payment::STATUS_SUCCESSFUL => 'Successful',
            Payment::STATUS_FAILED => 'Failed',
            Payment::STATUS_NEEDS_REVIEW => 'Needs review',
            Payment::STATUS_PARTIALLY_REFUNDED => 'Partially refunded',
            Payment::STATUS_REFUNDED => 'Refunded',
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
                    ->orWhere('customer_phone', 'ilike', $needle)
                    ->orWhereHas('payments', function ($payments) use ($needle): void {
                        $payments->where('reference', 'ilike', $needle)
                            ->orWhere('provider_transaction_id', 'ilike', $needle);
                    });
            });
        }

        if (in_array($filters['status'], Order::statusOptions(), true)) {
            $query->where('status', $filters['status']);
        } else {
            $filters['status'] = '';
        }

        if ($filters['payment_status'] === 'none') {
            $query->whereDoesntHave('payments');
        } elseif (array_key_exists($filters['payment_status'], $paymentStatuses)) {
            $paymentStatus = $filters['payment_status'];
            $query->whereHas('latestPayment', fn ($payments) => $payments->where('status', $paymentStatus));
        } else {
            $filters['payment_status'] = '';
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
                'is_guest' => $order->user_id === null,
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
            'paymentStatuses' => collect($paymentStatuses)
                ->map(fn (string $label, string $value): array => [
                    'value' => $value,
                    'label' => $label,
                ])
                ->values()
                ->all(),
        ]);
    }

    public function show(Order $order): Response
    {
        $order->load([
            'items',
            'payments.refundedBy',
            'statusHistory.user',
            'internalNotes.user',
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

        $hasCapturedPayment = $order->payments->contains(
            fn (Payment $payment): bool => $payment->hasCapturedFunds()
        );

        $quote = is_array($order->delivery_quote) ? $order->delivery_quote : [];
        $quoteExpiresAt = $order->delivery_quote_expires_at;

        if ($quoteExpiresAt === null && is_string($quote['expires_at'] ?? null)) {
            try {
                $quoteExpiresAt = CarbonImmutable::parse($quote['expires_at']);
            } catch (\Throwable) {
                $quoteExpiresAt = null;
            }
        }

        $paymentIds = $order->payments->pluck('id')->all();
        $paymentReferences = $order->payments->pluck('reference')->filter()->values()->all();

        $webhooks = $paymentIds === [] && $paymentReferences === []
            ? collect()
            : PaymentWebhookEvent::query()
                ->where(function ($inner) use ($paymentIds, $paymentReferences): void {
                    if ($paymentIds !== []) {
                        $inner->whereIn('payment_id', $paymentIds);
                    }

                    if ($paymentReferences !== []) {
                        $method = $paymentIds !== [] ? 'orWhereIn' : 'whereIn';
                        $inner->{$method}('reference', $paymentReferences);
                    }
                })
                ->orderByDesc('received_at')
                ->orderByDesc('id')
                ->limit(50)
                ->get();

        return Inertia::render('admin/orders/show', [
            'order' => [
                'order_number' => $order->order_number,
                'status' => $order->status,
                'status_label' => $order->statusLabel(),
                'customer' => [
                    'name' => $order->customer_name,
                    'email' => $order->customer_email,
                    'phone' => $order->customer_phone,
                    'is_guest' => $order->user_id === null,
                ],
                'address' => $order->delivery_address,
                'notes' => $order->delivery_notes,
                'placed_at_label' => $order->placed_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'paid_at_label' => $order->paid_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'dispatched_at_label' => $order->dispatched_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'delivered_at_label' => $order->delivered_at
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
                    'quantity' => (int) $item->quantity,
                    'unit_price_label' => Kes::format($item->unit_price),
                    'line_total_label' => Kes::format($item->line_total),
                ])->values()->all(),
                'subtotal_label' => Kes::format($order->subtotal),
                'delivery_fee_label' => Kes::format($order->delivery_fee),
                'total_label' => Kes::format($order->total),
                'delivery' => [
                    'provider_label' => $quote['provider_label'] ?? null,
                    'eta_label' => $quote['eta_label'] ?? null,
                    'quote_id' => $quote['quote_id'] ?? $order->delivery_quote_id,
                    'fee_label' => $quote['fee_label'] ?? Kes::format($order->delivery_fee),
                    'expires_at_label' => $quoteExpiresAt
                        ?->timezone(config('app.timezone'))
                        ->format('j M Y, g:ia'),
                    'pickup' => is_array($quote['pickup'] ?? null) ? $quote['pickup'] : null,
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
                'webhooks' => $webhooks->map(fn (PaymentWebhookEvent $event): array => [
                    'id' => $event->id,
                    'provider_label' => $this->gateways->providerLabel($event->provider),
                    'event_id' => $event->event_id,
                    'event_type' => $event->event_type,
                    'reference' => $event->reference,
                    'status' => $event->status,
                    'note' => $event->note,
                    'received_at_label' => $event->received_at
                        ?->timezone(config('app.timezone'))
                        ->format('j M Y, g:ia'),
                    'processed_at_label' => $event->processed_at
                        ?->timezone(config('app.timezone'))
                        ->format('j M Y, g:ia'),
                ])->values()->all(),
                'internal_notes' => $order->internalNotes->map(fn ($note): array => [
                    'id' => $note->id,
                    'body' => $note->body,
                    'user_name' => $note->user?->name,
                    'created_at_label' => $note->created_at
                        ?->timezone(config('app.timezone'))
                        ->format('j M Y, g:ia'),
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
                'restock_choice_required' => in_array($order->status, [
                    Order::STATUS_PAID,
                    Order::STATUS_PROCESSING,
                ], true),
                'has_captured_payment' => $hasCapturedPayment,
                'can_refund' => $refundablePayment !== null,
                'refundable_amount' => $refundablePayment?->refundableAmount() ?? 0,
                'refundable_amount_label' => Kes::format($refundablePayment?->refundableAmount() ?? 0),
            ],
        ]);
    }

    public function storeNote(Request $request, Order $order): RedirectResponse
    {
        if (is_string($request->input('body'))) {
            $request->merge(['body' => trim((string) $request->input('body'))]);
        }

        $validated = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:2000'],
        ], [
            'body.required' => 'Write a note before saving it.',
            'body.min' => 'Internal note must be at least 2 characters.',
        ]);

        $order->internalNotes()->create([
            'user_id' => $request->user()?->id,
            'body' => $validated['body'],
        ]);

        return back()->with('success', "Internal note added to order {$order->order_number}.");
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
            'restock' => ['sometimes', 'boolean'],
        ]);

        $previousStatus = $order->status;
        $restock = array_key_exists('restock', $validated) ? (bool) $validated['restock'] : true;
        $wasCaptured = $order->payments()->get()->contains(fn (Payment $payment): bool => $payment->hasCapturedFunds());

        try {
            $updated = $this->payments->cancel(
                $order,
                $request->user(),
                $validated['note'] ?? null,
                $restock,
            );
        } catch (ValidationException $exception) {
            return back()->with('error', collect($exception->errors())->flatten()->first() ?? 'Order could not be cancelled.');
        }

        $message = "Order {$updated->order_number} cancelled (was ".Order::statusLabelFor($previousStatus).').';

        if ($updated->stock_released_at !== null) {
            $message .= ' Any reserved stock was restored.';
        } elseif (! $restock && in_array($previousStatus, [Order::STATUS_PAID, Order::STATUS_PROCESSING], true)) {
            $message .= ' Stock was not restocked.';
        }

        if ($wasCaptured) {
            $message .= ' Record the refund once the money has been returned.';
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
            'restock' => ['sometimes', 'boolean'],
            'courier_name' => ['nullable', 'string', 'max:120'],
            'tracking_reference' => ['nullable', 'string', 'max:120'],
            'delivered_to' => ['nullable', 'string', 'max:120'],
        ]);

        $previousLabel = $order->statusLabel();
        $extra = [
            'restock' => array_key_exists('restock', $validated) ? (bool) $validated['restock'] : true,
            'courier_name' => $validated['courier_name'] ?? null,
            'tracking_reference' => $validated['tracking_reference'] ?? null,
            'delivered_to' => $validated['delivered_to'] ?? null,
        ];

        try {
            $updated = $this->payments->updateStatus(
                $order,
                $validated['status'],
                $request->user(),
                $validated['note'] ?? null,
                $extra,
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
