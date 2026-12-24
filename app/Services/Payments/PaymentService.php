<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Checkout\OrderLifecycleService;
use App\Services\Checkout\OrderReservationService;
use App\Services\Checkout\OrderStateMachine;
use App\Services\Orders\OrderNotifier;
use App\Services\Settings\StoreSettings;
use App\Support\Kes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly PaymentStateMachine $payments,
        private readonly OrderLifecycleService $lifecycle,
        private readonly OrderReservationService $reservations,
        private readonly OrderStateMachine $orderStates,
        private readonly PaymentNotifier $notifier,
        private readonly OrderNotifier $orderNotifier,
        private readonly StoreSettings $settings,
    ) {}

    /**
     * Start (or resume) a hosted payment attempt for an order that is still awaiting payment.
     *
     * @throws PaymentGatewayException
     * @throws ValidationException
     */
    public function beginPayment(Order $order, ?string $method = null): Payment
    {
        if ($order->status !== Order::STATUS_PENDING_PAYMENT) {
            throw ValidationException::withMessages([
                'payment' => $order->status === Order::STATUS_EXPIRED
                    ? "Order {$order->order_number}’s reservation has expired and can no longer be paid online. Please place a new order."
                    : "Order {$order->order_number} is not awaiting payment ({$order->statusLabel()}).",
            ]);
        }

        if ($order->reservationHasLapsed()) {
            $this->reservations->expireOrder($order, 'reservation_expired', OrderStatusHistory::SOURCE_SYSTEM, null, 'Reservation lapsed before payment started.');
            $order->refresh();

            throw ValidationException::withMessages([
                'payment' => "Order {$order->order_number}’s reservation has expired and its stock was released. Please place a new order.",
            ]);
        }

        if (! $this->gateways->available()) {
            throw ValidationException::withMessages([
                'payment' => 'Online payments are not available right now. Please try again shortly.',
            ]);
        }

        $gateway = $this->gateways->current();
        $provider = $gateway->identifier();
        $channels = match ($method) {
            Order::PAYMENT_MPESA => ['mobile_money'],
            Order::PAYMENT_CARD => ['card'],
            default => null,
        };

        $existing = $order->payments()
            ->where('provider', $provider)
            ->where('status', Payment::STATUS_PENDING)
            ->whereNotNull('authorization_url')
            ->when($method !== null, fn ($query) => $query->where('gateway_payload->payment_method', $method))
            ->orderByDesc('id')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $reference = $this->generateReference($order);

        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'provider' => $provider,
            'reference' => $reference,
            'amount' => $order->total,
            'currency' => $order->currency,
            'status' => Payment::STATUS_PENDING,
            'channel' => $method === Order::PAYMENT_MPESA ? 'mobile_money' : ($method === Order::PAYMENT_CARD ? 'card' : null),
        ]);

        try {
            $session = $gateway->initialize(new PaymentRequest(
                reference: $reference,
                amount: (float) $order->total,
                currency: $order->currency,
                email: $order->customer_email,
                callbackUrl: route('payments.callback', ['provider' => $provider]),
                metadata: [
                    'order_number' => $order->order_number,
                    'order_id' => $order->id,
                    'customer_name' => $order->customer_name,
                ],
                customerName: $order->customer_name,
                channels: $channels,
            ));
        } catch (PaymentGatewayException $exception) {
            $payment->forceFill([
                'status' => Payment::STATUS_FAILED,
                'failure_reason' => Str::limit($exception->getMessage(), 180, ''),
            ])->save();

            throw $exception;
        }

        $payment->forceFill([
            'authorization_url' => $session->authorizationUrl,
            'gateway_payload' => [
                'initialized' => $session->raw,
                'access_code' => $session->accessCode,
                'payment_method' => $method,
            ],
        ])->save();

        return $payment;
    }

    /**
     * Apply a verified gateway result (callback or webhook) to the payment and its order.
     */
    public function handleResult(
        Payment $payment,
        PaymentResult $result,
        string $source = OrderStatusHistory::SOURCE_CALLBACK,
    ): PaymentOutcome {
        $outcome = DB::transaction(function () use ($payment, $result, $source): PaymentOutcome {
            $lockedPayment = Payment::query()->lockForUpdate()->find($payment->id);

            if ($lockedPayment === null) {
                return new PaymentOutcome(PaymentOutcome::IGNORED, 'Payment record not found.');
            }

            $order = Order::query()->lockForUpdate()->find($lockedPayment->order_id);

            if ($order === null) {
                return new PaymentOutcome(PaymentOutcome::IGNORED, 'Order not found.', null, $lockedPayment);
            }

            if ($result->isFailed()) {
                return $this->settleFailure($order, $lockedPayment, $result);
            }

            if ($result->isPending()) {
                return new PaymentOutcome(PaymentOutcome::PENDING, null, $order, $lockedPayment);
            }

            // From here the gateway reports the transaction as successful.
            if ($lockedPayment->isSuccessful() || $lockedPayment->isPartiallyRefunded() || $lockedPayment->isRefunded()) {
                return new PaymentOutcome(PaymentOutcome::PAID_DUPLICATE, 'Payment was already settled.', $order, $lockedPayment);
            }

            if ($lockedPayment->isNeedsReview()) {
                return new PaymentOutcome(PaymentOutcome::REVIEW, $lockedPayment->review_reason, $order, $lockedPayment);
            }

            $mismatch = $this->mismatchReason($order, $lockedPayment, $result);

            if ($mismatch !== null) {
                return $this->flagMismatch($order, $lockedPayment, $result, $mismatch, $source);
            }

            if ($order->status === Order::STATUS_PENDING_PAYMENT) {
                if (! $order->reservationHasLapsed()) {
                    $this->markPaymentSuccessful($lockedPayment, $result);
                    $this->lifecycle->transition($order, Order::STATUS_PAID, 'payment_confirmed', null, $source, null, [
                        'paid_at' => $result->paidAt ?? now(),
                        'stock_confirmed_at' => now(),
                    ]);

                    return new PaymentOutcome(PaymentOutcome::PAID, null, $order, $lockedPayment, notify: true);
                }

                // The reservation lapsed between placement and settlement: release it first,
                // then treat the payment as late.
                $this->reservations->expireOrder($order, 'reservation_expired', $source, null, 'Reservation lapsed before payment confirmation.');
                $order = Order::query()->lockForUpdate()->find($order->id) ?? $order;
            }

            if ($order->status === Order::STATUS_EXPIRED) {
                $reserved = $this->reserveStockForLatePayment($order);
                $this->markPaymentSuccessful($lockedPayment, $result);

                if ($reserved) {
                    $this->lifecycle->transition(
                        $order,
                        Order::STATUS_PAID,
                        'late_payment_reserved',
                        'Payment received after the reservation expired; stock was re-reserved.',
                        $source,
                        null,
                        [
                            'paid_at' => $result->paidAt ?? now(),
                            'stock_confirmed_at' => now(),
                            'stock_released_at' => null,
                        ],
                    );

                    return new PaymentOutcome(PaymentOutcome::PAID_LATE, null, $order, $lockedPayment, notify: true);
                }

                $reason = 'Payment received after the reservation expired and stock is no longer available.';

                $lockedPayment->forceFill([
                    'review_reason' => Str::limit($reason, 180, ''),
                ])->save();

                $this->lifecycle->transition($order, Order::STATUS_PAYMENT_REVIEW, 'late_payment_stock_unavailable', $reason, $source);

                return new PaymentOutcome(PaymentOutcome::REVIEW, $reason, $order, $lockedPayment, notify: true);
            }

            // The order is already paid, cancelled, refunded or under review: this attempt is extra money.
            return $this->flagDuplicatePayment($order, $lockedPayment, $result, $source);
        });

        if ($outcome->isPaid() && $outcome->order !== null && $outcome->payment !== null) {
            $this->notifier->paymentConfirmed(
                $outcome->order->fresh('items') ?? $outcome->order,
                $outcome->payment,
            );
        } elseif ($outcome->isReview() && $outcome->notify && $outcome->order !== null) {
            $this->notifier->paymentReview(
                $outcome->order->fresh('items') ?? $outcome->order,
                $outcome->payment?->fresh(),
                $outcome->reason ?? 'A payment needs manual review.',
            );
        }

        return $outcome;
    }

    /**
     * Process an already-stored webhook event against the matching payment.
     */
    public function handleWebhookEvent(PaymentWebhookEvent $event, PaymentWebhook $webhook): PaymentOutcome
    {
        if ($webhook->isIgnored()) {
            $event->forceFill([
                'status' => PaymentWebhookEvent::STATUS_IGNORED,
                'note' => 'Event type is not handled.',
                'processed_at' => now(),
            ])->save();

            return new PaymentOutcome(PaymentOutcome::IGNORED, 'Event type is not handled.');
        }

        $payment = $webhook->reference !== null
            ? Payment::query()->where('reference', $webhook->reference)->first()
            : null;

        if ($payment === null) {
            $event->forceFill([
                'status' => PaymentWebhookEvent::STATUS_IGNORED,
                'note' => 'Unknown payment reference.',
                'processed_at' => now(),
            ])->save();

            return new PaymentOutcome(PaymentOutcome::IGNORED, 'Unknown payment reference.');
        }

        if ($payment->provider !== $event->provider) {
            $event->forceFill([
                'payment_id' => $payment->id,
                'status' => PaymentWebhookEvent::STATUS_IGNORED,
                'note' => 'Provider mismatch for this payment.',
                'processed_at' => now(),
            ])->save();

            return new PaymentOutcome(PaymentOutcome::IGNORED, 'Provider mismatch for this payment.');
        }

        $outcome = $this->handleResult($payment, $webhook->toResult(), OrderStatusHistory::SOURCE_WEBHOOK);

        $eventStatus = match ($outcome->status) {
            PaymentOutcome::PAID, PaymentOutcome::PAID_LATE, PaymentOutcome::FAILED, PaymentOutcome::PENDING => PaymentWebhookEvent::STATUS_PROCESSED,
            PaymentOutcome::PAID_DUPLICATE => PaymentWebhookEvent::STATUS_DUPLICATE,
            PaymentOutcome::REVIEW => $outcome->notify ? PaymentWebhookEvent::STATUS_FLAGGED : PaymentWebhookEvent::STATUS_DUPLICATE,
            default => $outcome->reason === 'Payment was already settled.'
                ? PaymentWebhookEvent::STATUS_DUPLICATE
                : PaymentWebhookEvent::STATUS_IGNORED,
        };

        $event->forceFill([
            'payment_id' => $outcome->payment?->id ?? $payment->id,
            'status' => $eventStatus,
            'note' => $outcome->reason !== null ? Str::limit($outcome->reason, 180, '') : null,
            'processed_at' => now(),
        ])->save();

        return $outcome;
    }

    /**
     * Record a full or partial manual refund against the order's captured payment.
     *
     * @throws ValidationException
     */
    public function refund(Order $order, User $actor, float $amount, string $reference, ?string $note = null): Payment
    {
        return DB::transaction(function () use ($order, $actor, $amount, $reference, $note): Payment {
            $lockedOrder = Order::query()->lockForUpdate()->find($order->id);

            if ($lockedOrder === null) {
                throw ValidationException::withMessages(['order' => 'Order not found.']);
            }

            $payment = Payment::query()
                ->where('order_id', $lockedOrder->id)
                ->whereIn('status', [Payment::STATUS_SUCCESSFUL, Payment::STATUS_PARTIALLY_REFUNDED])
                ->orderByDesc('paid_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($payment === null) {
                if ($lockedOrder->status === Order::STATUS_REFUNDED) {
                    throw ValidationException::withMessages([
                        'refund' => "Order {$lockedOrder->order_number} has already been fully refunded.",
                    ]);
                }

                throw ValidationException::withMessages([
                    'refund' => "Order {$lockedOrder->order_number} has no captured payment to refund.",
                ]);
            }

            $remaining = $payment->refundableAmount();

            if ($remaining <= 0) {
                throw ValidationException::withMessages([
                    'refund' => "The payment for order {$lockedOrder->order_number} has already been fully refunded.",
                ]);
            }

            $amount = round($amount, 2);

            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Refund amount must be greater than zero.']);
            }

            if ($amount > $remaining + 0.001) {
                throw ValidationException::withMessages([
                    'amount' => 'Refund amount cannot exceed the refundable balance of '.Kes::format($remaining).'.',
                ]);
            }

            $reference = trim($reference);

            if ($reference === '') {
                throw ValidationException::withMessages(['reference' => 'A refund reference is required.']);
            }

            $newRefunded = round((float) $payment->refunded_amount + $amount, 2);
            $isFull = $newRefunded >= (float) $payment->amount - 0.001;
            $targetStatus = $isFull ? Payment::STATUS_REFUNDED : Payment::STATUS_PARTIALLY_REFUNDED;

            $this->payments->assert($payment->status, $targetStatus);

            $payment->forceFill([
                'status' => $targetStatus,
                'refunded_amount' => $newRefunded,
                'refunded_at' => now(),
                'refunded_by_id' => $actor->id,
                'refund_reference' => Str::limit($reference, 120, ''),
                'refund_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            ])->save();

            $summary = 'Refund of '.Kes::format($amount).' recorded (ref '.$reference.').';

            if ($isFull && $this->orderStates->can($lockedOrder->status, Order::STATUS_REFUNDED)) {
                $this->lifecycle->transition(
                    $lockedOrder,
                    Order::STATUS_REFUNDED,
                    'refund_recorded',
                    $summary,
                    OrderStatusHistory::SOURCE_ADMIN,
                    $actor->id,
                    ['refunded_at' => now()],
                );
            } else {
                $this->lifecycle->recordEvent(
                    $lockedOrder,
                    $isFull ? 'refund_recorded' : 'partial_refund_recorded',
                    $summary,
                    OrderStatusHistory::SOURCE_ADMIN,
                    $actor->id,
                );
            }

            return $payment;
        });
    }

    /**
     * Cancel an unfulfilled order, optionally reusing its stock back into inventory.
     *
     * @throws ValidationException
     */
    public function cancel(Order $order, User $actor, ?string $note = null, bool $restock = true): Order
    {
        [$updated, $fromStatus] = DB::transaction(function () use ($order, $actor, $note, $restock): array {
            $locked = Order::query()->lockForUpdate()->find($order->id);

            if ($locked === null) {
                throw ValidationException::withMessages(['order' => 'Order not found.']);
            }

            $fromStatus = (string) $locked->status;
            $updated = $this->cancelLocked($locked, $actor, $note, $restock);

            return [$updated, $fromStatus];
        });

        if ($fromStatus !== Order::STATUS_CANCELLED) {
            $this->orderNotifier->statusChanged($updated, Order::STATUS_CANCELLED, $note);
        }

        return $updated;
    }

    /**
     * Apply a manual admin status change allowed by the order state machine.
     *
     * @param  array<string, mixed>  $extra
     *
     * @throws ValidationException
     */
    public function updateStatus(
        Order $order,
        string $toStatus,
        User $actor,
        ?string $note = null,
        array $extra = [],
    ): Order {
        [$updated, $fromStatus, $settledPayment] = DB::transaction(function () use ($order, $toStatus, $actor, $note, $extra): array {
            $locked = Order::query()->lockForUpdate()->find($order->id);

            if ($locked === null) {
                throw ValidationException::withMessages(['order' => 'Order not found.']);
            }

            if (! in_array($toStatus, $this->orderStates->manualTargets($locked->status), true)) {
                $targetLabel = in_array($toStatus, Order::statusOptions(), true)
                    ? Order::statusLabelFor($toStatus)
                    : $toStatus;

                throw ValidationException::withMessages([
                    'status' => "Order {$locked->order_number} cannot be manually moved from {$locked->statusLabel()} to {$targetLabel}.",
                ]);
            }

            $fromStatus = (string) $locked->status;

            if ($toStatus === Order::STATUS_CANCELLED) {
                $updated = $this->cancelLocked($locked, $actor, $note, (bool) ($extra['restock'] ?? true));

                return [$updated, $fromStatus, null];
            }

            $attributes = [];
            $settledPayment = null;

            if ($toStatus === Order::STATUS_PAID) {
                $attributes['paid_at'] = $locked->paid_at ?? now();

                if ($locked->stock_confirmed_at === null && $locked->stock_released_at === null) {
                    $attributes['stock_confirmed_at'] = now();
                }

                $settledPayment = $this->markLatestPaymentAccepted($locked);
            } elseif ($toStatus === Order::STATUS_PROCESSING) {
                $attributes['paid_at'] = $locked->paid_at ?? now();
            } elseif ($toStatus === Order::STATUS_DISPATCHED) {
                $attributes['dispatched_at'] = now();

                $courier = trim((string) ($extra['courier_name'] ?? ''));

                if ($courier !== '') {
                    $attributes['courier_name'] = Str::limit($courier, 120, '');
                }

                $courierType = trim((string) ($extra['courier_type'] ?? ''));

                if (in_array($courierType, [Order::COURIER_OWN_DRIVER, Order::COURIER_EXTERNAL], true)) {
                    $attributes['courier_type'] = $courierType;
                }

                if (array_key_exists('courier_cost', $extra) && $extra['courier_cost'] !== null && $extra['courier_cost'] !== '') {
                    $attributes['courier_cost'] = round(max(0, (float) $extra['courier_cost']), 2);
                }

                $tracking = trim((string) ($extra['tracking_reference'] ?? ''));

                if ($tracking !== '') {
                    $attributes['tracking_reference'] = Str::limit($tracking, 120, '');
                }
            } elseif ($toStatus === Order::STATUS_DELIVERED) {
                $attributes['delivered_at'] = now();

                $recipient = trim((string) ($extra['delivered_to'] ?? ''));

                if ($recipient === '') {
                    $recipient = trim((string) ($locked->delivery_address['name'] ?? $locked->customer_name));
                }

                if ($recipient !== '') {
                    $attributes['delivered_to'] = Str::limit($recipient, 120, '');
                }

                if ($locked->isCod() && $this->settleCodPayment($locked)) {
                    $attributes['paid_at'] = $locked->paid_at ?? now();
                }
            }

            $this->lifecycle->transition(
                $locked,
                $toStatus,
                'manual_status_update',
                $note,
                OrderStatusHistory::SOURCE_ADMIN,
                $actor->id,
                $attributes,
            );

            return [$locked, $fromStatus, $settledPayment];
        });

        if ($toStatus === Order::STATUS_PAID && $settledPayment !== null) {
            $this->notifier->paymentConfirmed($updated->fresh('items') ?? $updated, $settledPayment);
        } else {
            $this->orderNotifier->statusChanged($updated, $toStatus, $note);
        }

        return $updated;
    }

    private function cancelLocked(Order $order, User $actor, ?string $note, bool $restock = true): Order
    {
        $previousStatus = (string) $order->status;

        if (! in_array($previousStatus, [
            Order::STATUS_PENDING_PAYMENT,
            Order::STATUS_PAYMENT_REVIEW,
            Order::STATUS_PAID,
            Order::STATUS_PROCESSING,
        ], true)) {
            throw ValidationException::withMessages([
                'status' => "Order {$order->order_number} cannot be cancelled while it is {$order->statusLabel()}.",
            ]);
        }

        $this->failPendingCodPayments($order);

        $mustRestoreHeldStock = in_array($previousStatus, [
            Order::STATUS_PENDING_PAYMENT,
            Order::STATUS_PAYMENT_REVIEW,
        ], true);
        $shouldRestock = $mustRestoreHeldStock || $restock;
        $restored = $shouldRestock
            ? $this->releaseReservedStock($order, $actor->id, 'order_cancelled', "Cancelled order {$order->order_number}")
            : 0;

        $attributes = ['cancelled_at' => now()];
        $noteText = $note !== null && trim($note) !== '' ? trim($note) : null;

        if ($restored > 0) {
            $attributes['stock_released_at'] = now();
            $noteText = trim(($noteText !== null ? $noteText.' ' : '')."Reserved stock restored ({$restored} unit(s)).");
        } elseif (! $shouldRestock) {
            $noteText = trim(($noteText !== null ? $noteText.' ' : '').'Stock was not restocked.');
        }

        $this->lifecycle->transition(
            $order,
            Order::STATUS_CANCELLED,
            'manual_cancel',
            $noteText,
            OrderStatusHistory::SOURCE_ADMIN,
            $actor->id,
            $attributes,
        );

        return $order;
    }

    private function settleCodPayment(Order $order): bool
    {
        $payment = Payment::query()
            ->where('order_id', $order->id)
            ->where('provider', 'cod')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();

        if ($payment === null) {
            return false;
        }

        if ($payment->isPending()) {
            $this->payments->assert($payment->status, Payment::STATUS_SUCCESSFUL);

            $payment->forceFill([
                'status' => Payment::STATUS_SUCCESSFUL,
                'paid_at' => now(),
                'failure_reason' => null,
                'review_reason' => null,
            ])->save();
        }

        return $payment->fresh()?->hasCapturedFunds() ?? false;
    }

    private function failPendingCodPayments(Order $order): void
    {
        $payments = Payment::query()
            ->where('order_id', $order->id)
            ->where('provider', 'cod')
            ->where('status', Payment::STATUS_PENDING)
            ->lockForUpdate()
            ->get();

        foreach ($payments as $payment) {
            $this->payments->assert($payment->status, Payment::STATUS_FAILED);

            $payment->forceFill([
                'status' => Payment::STATUS_FAILED,
                'failure_reason' => 'Order cancelled before cash was collected.',
            ])->save();
        }
    }

    private function markLatestPaymentAccepted(Order $order): ?Payment
    {
        $payment = Payment::query()
            ->where('order_id', $order->id)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();

        if ($payment === null) {
            return null;
        }

        if (in_array($payment->status, [
            Payment::STATUS_PENDING,
            Payment::STATUS_FAILED,
            Payment::STATUS_NEEDS_REVIEW,
        ], true)) {
            $this->payments->assert($payment->status, Payment::STATUS_SUCCESSFUL);

            $payment->forceFill([
                'status' => Payment::STATUS_SUCCESSFUL,
                'paid_at' => $payment->paid_at ?? now(),
                'failure_reason' => null,
                'review_reason' => null,
            ])->save();
        }

        $payment->refresh();

        return $payment->hasCapturedFunds() ? $payment : null;
    }

    private function settleFailure(Order $order, Payment $payment, PaymentResult $result): PaymentOutcome
    {
        if ($payment->isPending()) {
            $this->payments->assert($payment->status, Payment::STATUS_FAILED);

            $payment->forceFill([
                'status' => Payment::STATUS_FAILED,
                'failure_reason' => Str::limit($result->gatewayResponse ?? 'Payment was not completed.', 180, ''),
                'gateway_response' => $result->gatewayResponse !== null ? Str::limit($result->gatewayResponse, 180, '') : $payment->gateway_response,
                'gateway_payload' => $this->mergePayload($payment, $result),
            ])->save();

            return new PaymentOutcome(PaymentOutcome::FAILED, $payment->failure_reason, $order, $payment);
        }

        if ($payment->isFailed()) {
            return new PaymentOutcome(PaymentOutcome::FAILED, $payment->failure_reason, $order, $payment);
        }

        return new PaymentOutcome(PaymentOutcome::IGNORED, 'Payment was already settled.', $order, $payment);
    }

    private function flagMismatch(Order $order, Payment $payment, PaymentResult $result, string $reason, string $source): PaymentOutcome
    {
        if ($payment->isPending()) {
            $this->payments->assert($payment->status, Payment::STATUS_NEEDS_REVIEW);
        }

        $payment->forceFill([
            'status' => Payment::STATUS_NEEDS_REVIEW,
            'provider_transaction_id' => $result->gatewayReference ?? $payment->provider_transaction_id,
            'channel' => $result->channel ?? $payment->channel,
            'gateway_response' => $result->gatewayResponse !== null ? Str::limit($result->gatewayResponse, 180, '') : $payment->gateway_response,
            'gateway_payload' => $this->mergePayload($payment, $result),
            'review_reason' => Str::limit($reason, 180, ''),
        ])->save();

        if ($this->orderStates->can($order->status, Order::STATUS_PAYMENT_REVIEW)) {
            $this->lifecycle->transition($order, Order::STATUS_PAYMENT_REVIEW, 'payment_mismatch', $reason, $source);
        } else {
            $this->lifecycle->recordEvent($order, 'payment_mismatch', $reason, $source);
        }

        return new PaymentOutcome(PaymentOutcome::REVIEW, $reason, $order, $payment, notify: true);
    }

    private function flagDuplicatePayment(Order $order, Payment $payment, PaymentResult $result, string $source): PaymentOutcome
    {
        $reason = "Order {$order->order_number} is already {$order->statusLabel()} — this extra payment was captured but not applied.";

        if ($payment->isPending()) {
            $this->payments->assert($payment->status, Payment::STATUS_NEEDS_REVIEW);
        }

        $payment->forceFill([
            'status' => Payment::STATUS_NEEDS_REVIEW,
            'provider_transaction_id' => $result->gatewayReference ?? $payment->provider_transaction_id,
            'channel' => $result->channel ?? $payment->channel,
            'gateway_response' => $result->gatewayResponse !== null ? Str::limit($result->gatewayResponse, 180, '') : $payment->gateway_response,
            'gateway_payload' => $this->mergePayload($payment, $result),
            'review_reason' => Str::limit($reason, 180, ''),
        ])->save();

        $this->lifecycle->recordEvent($order, 'double_payment_detected', $reason, $source);

        return new PaymentOutcome(PaymentOutcome::REVIEW, $reason, $order, $payment, notify: true);
    }

    private function markPaymentSuccessful(Payment $payment, PaymentResult $result): void
    {
        if (! $payment->isSuccessful()) {
            $this->payments->assert($payment->status, Payment::STATUS_SUCCESSFUL);
        }

        $payment->forceFill([
            'status' => Payment::STATUS_SUCCESSFUL,
            'paid_at' => $result->paidAt ?? now(),
            'provider_transaction_id' => $result->gatewayReference ?? $payment->provider_transaction_id,
            'channel' => $result->channel ?? $payment->channel,
            'gateway_response' => $result->gatewayResponse !== null ? Str::limit($result->gatewayResponse, 180, '') : $payment->gateway_response,
            'gateway_payload' => $this->mergePayload($payment, $result),
            'failure_reason' => null,
            'review_reason' => null,
        ])->save();
    }

    private function mismatchReason(Order $order, Payment $payment, PaymentResult $result): ?string
    {
        $expectedMinor = Payment::toMinorUnits((string) $order->total);
        $expectedCurrency = strtoupper((string) $order->currency);
        $reasons = [];

        if ($result->reference !== $payment->reference) {
            $reported = $result->reference !== '' ? $result->reference : 'none';
            $reasons[] = "Reference mismatch: expected {$payment->reference} but the gateway reported {$reported}.";
        }

        if ($result->currency !== $expectedCurrency) {
            $reported = $result->currency !== '' ? $result->currency : 'none';
            $reasons[] = "Currency mismatch: expected {$expectedCurrency} but the gateway reported {$reported}.";
        }

        if ($result->amountMinor !== $expectedMinor) {
            $reasons[] = 'Amount mismatch: expected '.Kes::format($expectedMinor / 100).' but the gateway reported '.Kes::format($result->amountMinor / 100).'.';
        }

        $metadataOrder = $result->metadata['order_number'] ?? null;

        if (is_string($metadataOrder) && $metadataOrder !== '' && $metadataOrder !== $order->order_number) {
            $reasons[] = "Order metadata mismatch: expected {$order->order_number} but the gateway reported {$metadataOrder}.";
        }

        return $reasons === [] ? null : implode(' ', $reasons);
    }

    private function reserveStockForLatePayment(Order $order): bool
    {
        $items = $order->items()->get();

        $variantIds = $items->pluck('product_variant_id')->filter()->unique()->sort()->values()->all();

        if ($variantIds === []) {
            return false;
        }

        $variants = ProductVariant::query()
            ->whereIn('id', $variantIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $required = [];

        foreach ($items as $item) {
            $variantId = $item->product_variant_id;

            if ($variantId === null) {
                return false;
            }

            $variant = $variants->get($variantId);

            if ($variant === null || ! $variant->is_active) {
                return false;
            }

            $required[$variantId] = ($required[$variantId] ?? 0) + (int) $item->quantity;
        }

        foreach ($required as $variantId => $quantity) {
            if ((int) $variants->get($variantId)->stock < $quantity) {
                return false;
            }
        }

        foreach ($required as $variantId => $quantity) {
            $variant = $variants->get($variantId);
            $variant->decrement('stock', $quantity);
            $variant->refresh();

            StockMovement::record(
                $variant,
                -$quantity,
                'order_late_payment',
                null,
                "Late payment for {$order->order_number}",
            );
        }

        return true;
    }

    private function releaseReservedStock(Order $order, ?int $userId, string $movementReason, string $note): int
    {
        if ($order->stock_released_at !== null) {
            return 0;
        }

        $total = 0;

        foreach ($order->items()->get() as $item) {
            if ($item->product_variant_id === null) {
                continue;
            }

            $variant = ProductVariant::query()->lockForUpdate()->find($item->product_variant_id);

            if ($variant === null) {
                continue;
            }

            $quantity = (int) $item->quantity;
            $variant->increment('stock', $quantity);
            $variant->refresh();

            StockMovement::record($variant, $quantity, $movementReason, $userId, $note);

            $total += $quantity;
        }

        return $total;
    }

    private function mergePayload(Payment $payment, PaymentResult $result): array
    {
        $existing = is_array($payment->gateway_payload) ? $payment->gateway_payload : [];

        return array_merge($existing, ['verification' => $result->raw]);
    }

    private function generateReference(Order $order): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $candidate = 'PAY-'.$order->order_number.'-'.strtoupper(Str::random(6));

            if (! Payment::query()->where('reference', $candidate)->exists()) {
                return $candidate;
            }
        }

        return 'PAY-'.strtoupper(Str::random(24));
    }
}
