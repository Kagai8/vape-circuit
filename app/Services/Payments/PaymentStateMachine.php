<?php

namespace App\Services\Payments;

use App\Models\Payment;
use DomainException;

class PaymentStateMachine
{
    /**
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        Payment::STATUS_PENDING => [
            Payment::STATUS_SUCCESSFUL,
            Payment::STATUS_FAILED,
            Payment::STATUS_NEEDS_REVIEW,
        ],
        Payment::STATUS_FAILED => [
            Payment::STATUS_SUCCESSFUL,
            Payment::STATUS_NEEDS_REVIEW,
        ],
        Payment::STATUS_NEEDS_REVIEW => [
            Payment::STATUS_SUCCESSFUL,
            Payment::STATUS_FAILED,
        ],
        Payment::STATUS_SUCCESSFUL => [
            Payment::STATUS_PARTIALLY_REFUNDED,
            Payment::STATUS_REFUNDED,
        ],
        Payment::STATUS_PARTIALLY_REFUNDED => [
            Payment::STATUS_REFUNDED,
        ],
        Payment::STATUS_REFUNDED => [],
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
            throw new DomainException("Payment status cannot change from [{$from}] to [{$to}].");
        }
    }

    /**
     * @return list<string>
     */
    public function allowedTargets(string $from): array
    {
        return self::TRANSITIONS[$from] ?? [];
    }
}
