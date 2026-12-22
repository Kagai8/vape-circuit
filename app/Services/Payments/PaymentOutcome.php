<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;

final readonly class PaymentOutcome
{
    public const PAID = 'paid';

    public const PAID_LATE = 'paid_late';

    public const PAID_DUPLICATE = 'duplicate';

    public const REVIEW = 'review';

    public const FAILED = 'failed';

    public const PENDING = 'pending';

    public const IGNORED = 'ignored';

    public function __construct(
        public string $status,
        public ?string $reason = null,
        public ?Order $order = null,
        public ?Payment $payment = null,
        public bool $notify = false,
    ) {}

    public function isPaid(): bool
    {
        return in_array($this->status, [self::PAID, self::PAID_LATE], true);
    }

    public function isReview(): bool
    {
        return $this->status === self::REVIEW;
    }
}
