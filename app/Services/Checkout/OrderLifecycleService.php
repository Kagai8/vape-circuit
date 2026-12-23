<?php

namespace App\Services\Checkout;

use App\Models\Order;
use App\Models\OrderStatusHistory;

class OrderLifecycleService
{
    public function __construct(private readonly OrderStateMachine $machine) {}

    public function recordPlacement(
        Order $order,
        string $source = OrderStatusHistory::SOURCE_CHECKOUT,
        string $status = Order::STATUS_PENDING_PAYMENT,
    ): OrderStatusHistory {
        return $this->history(
            $order,
            null,
            $status,
            'order_placed',
            null,
            $source,
            $order->user_id,
        );
    }

    /**
     * Move an order to a new status and append it to the status history.
     *
     * @param  array<string, mixed>  $attributes  extra columns saved in the same write
     *
     * @throws \DomainException
     */
    public function transition(
        Order $order,
        string $to,
        string $reason,
        ?string $note = null,
        string $source = OrderStatusHistory::SOURCE_SYSTEM,
        ?int $userId = null,
        array $attributes = [],
    ): Order {
        $from = (string) $order->status;

        $this->machine->assert($from, $to);

        $order->forceFill([
            ...$attributes,
            'status' => $to,
        ])->save();

        $this->history($order, $from, $to, $reason, $note, $source, $userId);

        return $order;
    }

    /**
     * Record an event that does not change the order status (e.g. partial refund).
     */
    public function recordEvent(
        Order $order,
        string $reason,
        ?string $note = null,
        string $source = OrderStatusHistory::SOURCE_SYSTEM,
        ?int $userId = null,
    ): OrderStatusHistory {
        return $this->history($order, $order->status, $order->status, $reason, $note, $source, $userId);
    }

    private function history(
        Order $order,
        ?string $from,
        string $to,
        string $reason,
        ?string $note,
        string $source,
        ?int $userId,
    ): OrderStatusHistory {
        return $order->statusHistory()->create([
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
            'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            'source' => $source,
            'user_id' => $userId,
        ]);
    }
}
