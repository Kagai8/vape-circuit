<?php

namespace App\Services\Checkout;

use App\Models\Order;
use DomainException;

class OrderStateMachine
{
    /**
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        Order::STATUS_PENDING_PAYMENT => [
            Order::STATUS_PAID,
            Order::STATUS_PAYMENT_REVIEW,
            Order::STATUS_EXPIRED,
            Order::STATUS_CANCELLED,
        ],
        Order::STATUS_PAYMENT_REVIEW => [
            Order::STATUS_PAID,
            Order::STATUS_CANCELLED,
            Order::STATUS_REFUNDED,
        ],
        Order::STATUS_EXPIRED => [
            Order::STATUS_PAID,
            Order::STATUS_PAYMENT_REVIEW,
        ],
        Order::STATUS_PAID => [
            Order::STATUS_PROCESSING,
            Order::STATUS_DISPATCHED,
            Order::STATUS_CANCELLED,
            Order::STATUS_REFUNDED,
        ],
        Order::STATUS_PROCESSING => [
            Order::STATUS_DISPATCHED,
            Order::STATUS_CANCELLED,
            Order::STATUS_REFUNDED,
        ],
        Order::STATUS_DISPATCHED => [
            Order::STATUS_DELIVERED,
            Order::STATUS_REFUNDED,
        ],
        Order::STATUS_DELIVERED => [
            Order::STATUS_REFUNDED,
        ],
        Order::STATUS_CANCELLED => [
            Order::STATUS_REFUNDED,
        ],
        Order::STATUS_REFUNDED => [],
    ];

    /**
     * Status changes an admin may apply by hand from the order screen.
     *
     * @var array<string, list<string>>
     */
    public const MANUAL_TRANSITIONS = [
        Order::STATUS_PENDING_PAYMENT => [Order::STATUS_CANCELLED],
        Order::STATUS_PAYMENT_REVIEW => [Order::STATUS_PAID, Order::STATUS_CANCELLED],
        Order::STATUS_PAID => [
            Order::STATUS_PROCESSING,
            Order::STATUS_DISPATCHED,
            Order::STATUS_CANCELLED,
        ],
        Order::STATUS_PROCESSING => [
            Order::STATUS_DISPATCHED,
            Order::STATUS_CANCELLED,
        ],
        Order::STATUS_DISPATCHED => [Order::STATUS_DELIVERED],
    ];

    public function can(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /**
     * @throws DomainException
     */
    public function assert(string $from, string $to): void
    {
        if (! $this->can($from, $to)) {
            throw new DomainException("Order status cannot change from [{$from}] to [{$to}].");
        }
    }

    /**
     * @return list<string>
     */
    public function allowedTargets(string $from): array
    {
        return self::TRANSITIONS[$from] ?? [];
    }

    /**
     * @return list<string>
     */
    public function manualTargets(string $from): array
    {
        return self::MANUAL_TRANSITIONS[$from] ?? [];
    }
}
