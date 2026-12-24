<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderCommunication;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\ProductVariant;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Checkout\OrderStateMachine;
use App\Services\Orders\ManualOrderService;
use App\Services\Orders\OrderCommunicationService;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\PaymentNotifier;
use App\Services\Payments\PaymentService;
use App\Services\Settings\StoreSettings;
use App\Services\Sms\OrderSmsNotifier;
use App\Support\Kes;
use App\Support\TablePagination;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly PaymentGatewayManager $gateways,
        private readonly OrderStateMachine $states,
        private readonly ManualOrderService $manualOrders,
        private readonly OrderCommunicationService $communications,
        private readonly PaymentNotifier $paymentNotifier,
        private readonly OrderSmsNotifier $orderSms,
        private readonly StoreSettings $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): Response
    {
        $queueDefinitions = [
            'to_pack' => ['label' => 'Awaiting packing', 'status' => Order::STATUS_PAID],
            'dispatch_today' => ['label' => 'Dispatch today', 'status' => Order::STATUS_PROCESSING],
            'dispatched' => ['label' => 'In transit', 'status' => Order::STATUS_DISPATCHED],
            'delivered' => ['label' => 'Delivered', 'status' => Order::STATUS_DELIVERED],
        ];
        $queue = (string) $request->query('queue', '');
        $queue = array_key_exists($queue, $queueDefinitions) ? $queue : '';

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => $queue !== '' ? '' : (string) $request->query('status', ''),
            'payment_status' => (string) $request->query('payment_status', ''),
            'queue' => $queue,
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

        if ($queue !== '') {
            $query->where('status', $queueDefinitions[$queue]['status']);
        } elseif (in_array($filters['status'], Order::statusOptions(), true)) {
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
            ->paginate(TablePagination::resolve($request))
            ->withQueryString()
            ->through(function (Order $order): array {
                $quote = is_array($order->delivery_quote) ? $order->delivery_quote : [];
                $address = is_array($order->delivery_address) ? $order->delivery_address : [];
                $pickup = is_array($quote['pickup'] ?? null)
                    ? $quote['pickup']
                    : $this->settings->pickup();
                $destination = $order->isPickup()
                    ? $pickup
                    : ($address !== [] ? $address : ($quote['dropoff'] ?? []));
                $targets = collect($this->states->manualTargets($order->status))
                    ->reject(fn (string $status): bool => $status === Order::STATUS_CANCELLED)
                    ->map(fn (string $status): array => [
                        'value' => $status,
                        'label' => Order::statusLabelFor($status),
                    ])
                    ->values()
                    ->all();
                $refundablePayment = $order->latestPayment;

                return [
                    'order_number' => $order->order_number,
                    'url' => route('admin.orders.show', ['order' => $order->order_number]),
                    'customer_name' => $order->customer_name,
                    'customer_email' => $order->customer_email,
                    'customer_phone' => $order->customer_phone,
                    'is_guest' => $order->user_id === null,
                    'status' => $order->status,
                    'status_label' => $order->statusLabel(),
                    'delivery_method' => $order->deliveryMethod(),
                    'is_pickup' => $order->isPickup(),
                    'payment_method_label' => $order->paymentMethodLabel(),
                    'total' => (float) $order->total,
                    'total_label' => Kes::format($order->total),
                    'delivery_fee_label' => Kes::format($order->delivery_fee),
                    'items_count' => (int) ($order->items_count ?? 0),
                    'placed_at_label' => $order->placed_at
                        ?->timezone(config('app.timezone'))
                        ->format('j M Y, g:ia'),
                    'delivery' => [
                        'pickup' => $this->formatPlace($pickup),
                        'destination' => $order->isPickup()
                            ? $this->formatPlace($pickup)
                            : $this->formatPlace($destination),
                        'fee_label' => $quote['fee_label'] ?? Kes::format($order->delivery_fee),
                        'eta_label' => $quote['eta_label'] ?? null,
                        'provider_label' => $quote['provider_label'] ?? null,
                        'notes' => $order->delivery_notes,
                    ],
                    'payment' => $order->latestPayment !== null ? [
                        'status' => $order->latestPayment->status,
                        'status_label' => $order->latestPayment->statusLabel(),
                        'reference' => $order->latestPayment->reference,
                        'method' => $order->latestPayment->methodLabel(),
                        'provider_label' => $this->gateways->providerLabel($order->latestPayment->provider),
                    ] : null,
                    'actions' => [
                        'status_url' => route('admin.orders.status', ['order' => $order->order_number]),
                        'cancel_url' => route('admin.orders.cancel', ['order' => $order->order_number]),
                        'refund_url' => route('admin.orders.refund', ['order' => $order->order_number]),
                        'targets' => $targets,
                        'can_cancel' => in_array(Order::STATUS_CANCELLED, $this->states->manualTargets($order->status), true),
                        'restock_choice_required' => in_array($order->status, [Order::STATUS_PAID, Order::STATUS_PROCESSING], true),
                        'can_refund' => $refundablePayment !== null && $refundablePayment->refundableAmount() > 0,
                        'refundable_amount' => $refundablePayment?->refundableAmount() ?? 0,
                        'refundable_amount_label' => Kes::format($refundablePayment?->refundableAmount() ?? 0),
                        'has_captured_payment' => $order->latestPayment?->hasCapturedFunds() ?? false,
                    ],
                ];
            });

        $statusCounts = Order::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $totalOrders = (int) $statusCounts->sum();

        return Inertia::render('admin/orders/index', [
            'orders' => $orders,
            'filters' => $filters,
            'queues' => [
                ['value' => '', 'label' => 'All orders', 'count' => $totalOrders],
                ...collect($queueDefinitions)->map(fn (array $definition, string $value): array => [
                    'value' => $value,
                    'label' => $definition['label'],
                    'count' => (int) ($statusCounts[$definition['status']] ?? 0),
                ])->values()->all(),
            ],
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
            'communications',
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
                'delivery_method' => $order->deliveryMethod(),
                'is_pickup' => $order->isPickup(),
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
                    'courier_type' => $order->courier_type,
                    'courier_type_label' => $order->courierTypeLabel(),
                    'courier_cost' => $order->courier_cost !== null ? (float) $order->courier_cost : null,
                    'courier_cost_label' => $order->courier_cost !== null ? Kes::format($order->courier_cost) : null,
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
                'communications' => $this->communicationsPayload($order),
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
                'packing_slip_url' => route('admin.orders.packing-slip', ['order' => $order]),
                'record_manual_payment_url' => route('admin.orders.manual-payment', ['order' => $order]),
                'can_record_manual_payment' => in_array($order->status, [Order::STATUS_PENDING_PAYMENT, Order::STATUS_PAYMENT_REVIEW], true) && ! $hasCapturedPayment,
                'link_customer_url' => route('admin.orders.link-customer', ['order' => $order]),
                'can_link_customer' => $order->user_id === null,
                'customer_url' => route('admin.customers.show', ['customer' => $order->customer_email]),
                'resend_receipt_url' => route('admin.orders.resend-receipt', ['order' => $order]),
                'resend_status_url' => route('admin.orders.resend-status', ['order' => $order]),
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

        $this->audit->record($request, 'order.note_added', "Added internal note to order {$order->order_number}", $order, ['excerpt' => mb_strimwidth($validated['body'], 0, 120, '…')]);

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

        $this->audit->record($request, 'order.cancelled', "Cancelled order {$updated->order_number} (was ".Order::statusLabelFor($previousStatus).')', $updated, [
            'from_status' => $previousStatus,
            'restock' => $restock,
            'note' => $validated['note'] ?? null,
        ]);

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
            'courier_type' => ['nullable', 'string', Rule::in(array_keys(Order::courierTypeOptions()))],
            'courier_cost' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'tracking_reference' => ['nullable', 'string', 'max:120'],
            'delivered_to' => ['nullable', 'string', 'max:120'],
        ]);

        $previousLabel = $order->statusLabel();
        $extra = [
            'restock' => array_key_exists('restock', $validated) ? (bool) $validated['restock'] : true,
            'courier_name' => $validated['courier_name'] ?? null,
            'courier_type' => $validated['courier_type'] ?? null,
            'courier_cost' => $validated['courier_cost'] ?? null,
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

        $this->audit->record($request, 'order.status_updated', "Order {$updated->order_number}: {$previousLabel} → {$updated->statusLabel()}", $updated, [
            'from_status' => $order->status,
            'to_status' => $validated['status'],
            'note' => $validated['note'] ?? null,
            'courier_name' => $validated['courier_name'] ?? null,
            'courier_type' => $validated['courier_type'] ?? null,
            'courier_cost' => $validated['courier_cost'] ?? null,
            'tracking_reference' => $validated['tracking_reference'] ?? null,
        ]);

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

        $this->audit->record($request, 'order.refunded', 'Refund of '.Kes::format($validated['amount'])." recorded for order {$order->order_number}", $order, [
            'amount' => (float) $validated['amount'],
            'reference' => $validated['reference'],
            'payment_reference' => $payment->reference,
            'note' => $validated['note'] ?? null,
        ]);

        return redirect()
            ->route('admin.orders.show', ['order' => $order->order_number])
            ->with('success', 'Refund of '.Kes::format($validated['amount'])." recorded for order {$order->order_number} (ref {$validated['reference']} · payment {$payment->reference}).");
    }

    public function create(Request $request): Response
    {
        $delivery = $this->settings->delivery();
        $defaultFee = match ($delivery['provider']) {
            'own_driver' => $delivery['own_driver_fee'],
            'flat_rate' => $delivery['flat_rate_fee'],
            default => 0,
        };
        $variants = ProductVariant::query()
            ->where('is_active', true)
            ->whereHas('product', fn ($query) => $query->visible())
            ->with(['product.category:id,name'])
            ->orderBy('product_id')
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->map(fn (ProductVariant $variant): array => [
                'id' => $variant->id,
                'label' => $variant->product->name
                    .($variant->name ? " — {$variant->name}" : '')
                    .' ('.$variant->sku.')',
                'sku' => $variant->sku,
                'price' => (float) $variant->price,
                'price_label' => Kes::format($variant->price),
                'stock' => (int) $variant->stock,
            ])
            ->values()
            ->all();

        return Inertia::render('admin/orders/create', [
            'variants' => $variants,
            'customers' => User::query()->orderBy('name')->get(['id', 'name', 'email'])
                ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email])
                ->values()
                ->all(),
            'defaults' => [
                'customer_name' => (string) $request->query('customer_name', ''),
                'customer_email' => (string) $request->query('customer_email', ''),
                'customer_phone' => (string) $request->query('customer_phone', ''),
                'delivery_method' => Order::METHOD_DELIVERY,
                'delivery_fee' => $defaultFee,
                'city' => 'Nairobi',
            ],
            'pickup' => $this->settings->pickup(),
            'delivery_provider' => [
                'provider' => $delivery['provider'],
                'label' => match ($delivery['provider']) {
                    'own_driver' => 'Own driver',
                    'uber_direct' => 'Uber Direct',
                    default => 'Flat rate',
                },
                'fee' => $defaultFee,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $phone = $request->input('customer_phone');

        if (is_string($phone) || is_int($phone)) {
            $request->merge(['customer_phone' => (string) preg_replace('/[\s\-()]+/', '', trim((string) $phone))]);
        }

        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_email' => ['required', 'string', 'email', 'max:190'],
            'customer_phone' => ['required', 'string', 'max:20', 'regex:/^(?:\+?254|0)?[17]\d{8}$/'],
            'delivery_method' => ['required', 'string', 'in:delivery,pickup'],
            'address_line1' => ['required_if:delivery_method,delivery', 'nullable', 'string', 'max:160'],
            'address_line2' => ['nullable', 'string', 'max:160'],
            'area' => ['nullable', 'string', 'max:120'],
            'city' => ['required_if:delivery_method,delivery', 'nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:12', 'regex:/^[0-9]{5}$/'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'delivery_notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.variant_id' => ['required', 'integer', 'distinct', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'payment_mode' => ['required', 'in:unpaid,paid'],
            'payment_method' => ['nullable', 'in:cash,mpesa,bank_transfer,card,other'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'notify_customer' => ['sometimes', 'boolean'],
        ], [
            'customer_phone.regex' => 'Enter a valid Kenyan mobile number, e.g. 0712 345 678 or +254712345678.',
            'postal_code.regex' => 'Postal code should be 5 digits, e.g. 00100.',
            'items.required' => 'Add at least one product line.',
            'items.*.variant_id.distinct' => 'Each variant can only appear once — increase its quantity instead.',
        ]);

        try {
            $result = $this->manualOrders->create($request->user(), $validated);
        } catch (ValidationException $exception) {
            return back()->withInput()->with('error', collect($exception->errors())->flatten()->first() ?? 'Manual order could not be created.');
        }

        $order = $result['order'];
        $payment = $result['payment'];
        $notify = array_key_exists('notify_customer', $validated) ? (bool) $validated['notify_customer'] : true;

        if ($notify) {
            if ($payment !== null) {
                $this->paymentNotifier->paymentConfirmed($order->fresh('items') ?? $order, $payment);
            } else {
                $this->communications->orderReceived($order);
                $this->orderSms->placed($order);
            }
        }

        $this->audit->record($request, 'order.manual_created', "Created manual order {$order->order_number} for {$order->customer_name}", $order, [
            'total' => (float) $order->total,
            'delivery_method' => $order->delivery_method,
            'payment_mode' => $validated['payment_mode'],
            'payment_reference' => $payment?->reference,
            'items' => collect($validated['items'])->map(fn ($line): array => [
                'variant_id' => (int) $line['variant_id'],
                'quantity' => (int) $line['quantity'],
            ])->all(),
            'notify_customer' => $notify,
        ]);

        return redirect()
            ->route('admin.orders.show', ['order' => $order->order_number])
            ->with('success', "Manual order {$order->order_number} created".($payment !== null ? " and marked paid ({$payment->reference})." : ' awaiting payment.'));
    }

    public function bulk(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'order_numbers' => ['required', 'array', 'min:1', 'max:100'],
            'order_numbers.*' => ['required', 'string', 'distinct'],
            'action' => ['required', 'in:processing,dispatched,delivered,cancelled'],
            'note' => ['nullable', 'string', 'max:500'],
            'courier_name' => ['nullable', 'string', 'max:120'],
            'courier_type' => ['nullable', 'string', Rule::in(array_keys(Order::courierTypeOptions()))],
            'courier_cost' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'tracking_reference' => ['nullable', 'string', 'max:120'],
            'delivered_to' => ['nullable', 'string', 'max:120'],
        ], [
            'order_numbers.required' => 'Select at least one order.',
        ]);

        $orders = Order::query()
            ->whereIn('order_number', $validated['order_numbers'])
            ->get()
            ->keyBy('order_number');
        $updated = 0;
        $failures = [];
        $extra = [
            'courier_name' => $validated['courier_name'] ?? null,
            'courier_type' => $validated['courier_type'] ?? null,
            'courier_cost' => $validated['courier_cost'] ?? null,
            'tracking_reference' => $validated['tracking_reference'] ?? null,
            'delivered_to' => $validated['delivered_to'] ?? null,
        ];

        foreach ($validated['order_numbers'] as $number) {
            $order = $orders->get($number);

            if ($order === null) {
                $failures[] = "{$number}: order not found";

                continue;
            }

            try {
                if ($validated['action'] === Order::STATUS_CANCELLED) {
                    $this->payments->cancel(
                        $order,
                        $request->user(),
                        $validated['note'] ?? 'Bulk cancellation',
                        true,
                    );
                } else {
                    $this->payments->updateStatus(
                        $order,
                        $validated['action'],
                        $request->user(),
                        $validated['note'] ?? 'Bulk fulfillment update',
                        $extra,
                    );
                }
                $updated++;
            } catch (ValidationException $exception) {
                $failures[] = $number.': '.(collect($exception->errors())->flatten()->first() ?? 'not allowed');
            }
        }

        $label = Order::statusLabelFor($validated['action']);
        $requested = count($validated['order_numbers']);

        $this->audit->record(
            $request,
            'order.bulk_updated',
            "Bulk order update to {$label}: {$updated} of {$requested} succeeded",
            null,
            [
                'order_numbers' => $validated['order_numbers'],
                'action' => $validated['action'],
                'updated' => $updated,
                'failures' => $failures,
                'note' => $validated['note'] ?? null,
            ],
        );

        if ($updated === 0) {
            $detail = $failures !== [] ? ' '.implode('; ', array_slice($failures, 0, 3)) : '';

            return back()->with('error', "No orders were updated to {$label}.{$detail}");
        }

        if ($failures !== []) {
            return back()->with('warning', "Updated {$updated} of {$requested} orders to {$label}. Skipped: ".implode('; ', array_slice($failures, 0, 3)));
        }

        return back()->with('success', "Updated {$updated} order".($updated === 1 ? '' : 's')." to {$label}.");
    }

    /**
     * @param  array<string, mixed>|null  $place
     */
    private function formatPlace(?array $place): string
    {
        if ($place === null || $place === []) {
            return '';
        }

        $formatted = $place['formatted'] ?? null;

        if (is_string($formatted) && trim($formatted) !== '') {
            return trim($formatted);
        }

        $parts = array_filter([
            $place['name'] ?? null,
            $place['building'] ?? null,
            $place['line1'] ?? $place['address'] ?? null,
            $place['line2'] ?? null,
            $place['area'] ?? null,
            $place['city'] ?? null,
            $place['postal_code'] ?? null,
        ], fn ($part): bool => is_string($part) && trim($part) !== '');

        return implode(', ', array_map('trim', $parts));
    }

    public function packingSlip(Order $order)
    {
        $order->load('items');

        return response()->view('admin.orders.packing-slip', ['order' => $order]);
    }

    public function recordManualPayment(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:10000000'],
            'method' => ['required', 'in:cash,mpesa,bank_transfer,card,other'],
            'reference' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'method.required' => 'Choose how the payment was collected.',
        ]);

        try {
            $payment = $this->manualOrders->recordPayment($order, $request->user(), [
                'amount' => $validated['amount'],
                'channel' => $validated['method'],
                'reference' => $validated['reference'] ?? null,
                'note' => $validated['note'] ?? null,
            ]);
        } catch (ValidationException $exception) {
            return back()->with('error', collect($exception->errors())->flatten()->first() ?? 'Manual payment could not be recorded.');
        }

        $fresh = $order->fresh('items') ?? $order;
        $this->paymentNotifier->paymentConfirmed($fresh, $payment->fresh());
        $this->audit->record($request, 'order.manual_payment_recorded', "Recorded manual payment {$payment->reference} for order {$order->order_number}", $fresh, [
            'amount' => (float) $payment->amount,
            'method' => $payment->channel,
            'reference' => $payment->reference,
        ]);

        return redirect()
            ->route('admin.orders.show', ['order' => $order->order_number])
            ->with('success', 'Manual payment of '.Kes::format($payment->amount)." recorded for order {$order->order_number} ({$payment->reference}).");
    }

    public function linkCustomer(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:190'],
        ]);

        try {
            $user = $this->manualOrders->linkCustomer($order, $validated['email']);
        } catch (ValidationException $exception) {
            return back()->with('error', collect($exception->errors())->flatten()->first() ?? 'Customer could not be linked.');
        }

        $this->audit->record($request, 'order.customer_linked', "Linked order {$order->order_number} to account {$user->email}", $order, [
            'user_id' => $user->id,
            'email' => $user->email,
        ]);

        return back()->with('success', "Order {$order->order_number} is now linked to {$user->name} ({$user->email}).");
    }

    public function resendReceipt(Request $request, Order $order): RedirectResponse
    {
        $result = $this->communications->resendReceipt($order);
        $this->audit->record($request, 'order.receipt_resent', "Resent receipt email for order {$order->order_number}", $order, [
            'kind' => $result['kind'],
            'recipient' => $order->customer_email,
        ]);

        return back()->with('success', "Receipt email queued to {$order->customer_email}.");
    }

    public function resendStatus(Request $request, Order $order): RedirectResponse
    {
        $this->communications->statusUpdate($order, (string) $order->status, 'Status email resent by admin.');
        $this->orderSms->statusChanged($order, (string) $order->status);
        $this->audit->record($request, 'order.status_resent', "Resent status email for order {$order->order_number} ({$order->statusLabel()})", $order, [
            'status' => $order->status,
            'recipient' => $order->customer_email,
        ]);

        return back()->with('success', "Status email queued to {$order->customer_email}.");
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function communicationsPayload(Order $order): array
    {
        $emails = $order->communications->map(fn (OrderCommunication $entry): array => [
            'sort_key' => ($entry->created_at?->timestamp ?? 0).'-e-'.$entry->id,
            'id' => 'email-'.$entry->id,
            'channel' => OrderCommunication::CHANNEL_EMAIL,
            'kind_label' => OrderCommunication::kindLabelFor($entry->kind),
            'recipient' => $entry->recipient,
            'subject' => $entry->subject,
            'body' => $entry->body,
            'status' => $entry->status,
            'status_label' => OrderCommunication::statusLabelFor($entry->status),
            'error' => $entry->error,
            'created_at_label' => $entry->created_at?->timezone(config('app.timezone'))->format('j M Y, g:ia'),
            'sent_at_label' => $entry->sent_at?->timezone(config('app.timezone'))->format('j M Y, g:ia'),
        ]);

        $sms = SmsMessage::query()
            ->where('order_id', $order->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (SmsMessage $entry): array => [
                'sort_key' => ($entry->created_at?->timestamp ?? 0).'-s-'.$entry->id,
                'id' => 'sms-'.$entry->id,
                'channel' => OrderCommunication::CHANNEL_SMS,
                'kind_label' => SmsMessage::kindLabelFor($entry->kind),
                'recipient' => $entry->phone,
                'subject' => null,
                'body' => $entry->message,
                'status' => $entry->status,
                'status_label' => SmsMessage::statusLabelFor($entry->status),
                'error' => $entry->error,
                'created_at_label' => $entry->created_at?->timezone(config('app.timezone'))->format('j M Y, g:ia'),
                'sent_at_label' => $entry->sent_at?->timezone(config('app.timezone'))->format('j M Y, g:ia'),
            ]);

        return $emails
            ->concat($sms)
            ->sortByDesc('sort_key')
            ->values()
            ->map(fn (array $entry): array => collect($entry)->except('sort_key')->all())
            ->all();
    }
}
