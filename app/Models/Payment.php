<?php

namespace App\Models;

use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'order_id',
    'provider',
    'reference',
    'amount',
    'currency',
    'status',
    'authorization_url',
    'provider_transaction_id',
    'channel',
    'gateway_response',
    'gateway_payload',
    'paid_at',
    'failure_reason',
    'review_reason',
    'refunded_amount',
    'refunded_at',
    'refunded_by_id',
    'refund_reference',
    'refund_note',
])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_SUCCESSFUL = 'successful';

    public const STATUS_FAILED = 'failed';

    public const STATUS_NEEDS_REVIEW = 'needs_review';

    public const STATUS_PARTIALLY_REFUNDED = 'partially_refunded';

    public const STATUS_REFUNDED = 'refunded';

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'gateway_payload' => 'array',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    public static function toMinorUnits(float|int|string $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    public static function fromMinorUnits(int $minor): float
    {
        return round($minor / 100, 2);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function refundedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by_id');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isSuccessful(): bool
    {
        return $this->status === self::STATUS_SUCCESSFUL;
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    public function isNeedsReview(): bool
    {
        return $this->status === self::STATUS_NEEDS_REVIEW;
    }

    public function isRefunded(): bool
    {
        return $this->status === self::STATUS_REFUNDED;
    }

    public function isPartiallyRefunded(): bool
    {
        return $this->status === self::STATUS_PARTIALLY_REFUNDED;
    }

    public function hasCapturedFunds(): bool
    {
        return in_array($this->status, [
            self::STATUS_SUCCESSFUL,
            self::STATUS_PARTIALLY_REFUNDED,
            self::STATUS_REFUNDED,
        ], true);
    }

    public function refundableAmount(): float
    {
        if (! $this->hasCapturedFunds()) {
            return 0.0;
        }

        return max(0.0, round((float) $this->amount - (float) $this->refunded_amount, 2));
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Pending',
            self::STATUS_SUCCESSFUL => 'Successful',
            self::STATUS_FAILED => 'Failed',
            self::STATUS_NEEDS_REVIEW => 'Needs review',
            self::STATUS_PARTIALLY_REFUNDED => 'Partially refunded',
            self::STATUS_REFUNDED => 'Refunded',
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function methodLabel(): ?string
    {
        if ($this->channel === null || trim($this->channel) === '') {
            return null;
        }

        return match (strtolower($this->channel)) {
            'card' => 'Card',
            'mobile_money' => 'Mobile money',
            'bank' => 'Bank',
            'bank_transfer' => 'Bank transfer',
            'ussd' => 'USSD',
            'qr', 'visa_qr' => 'QR code',
            'apple_pay' => 'Apple Pay',
            'eft' => 'EFT',
            'cash_on_delivery' => 'Cash on delivery',
            default => ucfirst(str_replace('_', ' ', $this->channel)),
        };
    }
}
