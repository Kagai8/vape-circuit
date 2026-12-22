<?php

namespace App\Models;

use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'order_number',
    'user_id',
    'idempotency_key',
    'status',
    'customer_name',
    'customer_email',
    'customer_phone',
    'delivery_notes',
    'currency',
    'subtotal',
    'delivery_fee',
    'total',
    'delivery_provider',
    'delivery_quote_id',
    'delivery_eta_min',
    'delivery_eta_max',
    'delivery_quote_expires_at',
    'delivery_address',
    'delivery_quote',
    'stock_reserved_until',
    'stock_released_at',
    'placed_at',
    'paid_at',
    'stock_confirmed_at',
    'cancelled_at',
    'refunded_at',
    'courier_name',
    'tracking_reference',
    'dispatched_at',
    'delivered_at',
    'delivered_to',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    public const STATUS_PENDING_PAYMENT = 'pending_payment';

    public const STATUS_PAID = 'paid';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_DISPATCHED = 'dispatched';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_PAYMENT_REVIEW = 'payment_review';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REFUNDED = 'refunded';

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'total' => 'decimal:2',
            'delivery_eta_min' => 'integer',
            'delivery_eta_max' => 'integer',
            'delivery_quote_expires_at' => 'datetime',
            'delivery_address' => 'array',
            'delivery_quote' => 'array',
            'stock_reserved_until' => 'datetime',
            'stock_released_at' => 'datetime',
            'placed_at' => 'datetime',
            'paid_at' => 'datetime',
            'stock_confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'refunded_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'order_number';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('id');
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('id');
    }

    public function internalNotes(): HasMany
    {
        return $this->hasMany(OrderNote::class)->orderByDesc('id');
    }

    public function isPendingPayment(): bool
    {
        return $this->status === self::STATUS_PENDING_PAYMENT;
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isProcessing(): bool
    {
        return $this->status === self::STATUS_PROCESSING;
    }

    public function isDispatched(): bool
    {
        return $this->status === self::STATUS_DISPATCHED;
    }

    public function isDelivered(): bool
    {
        return $this->status === self::STATUS_DELIVERED;
    }

    public function isPaymentReview(): bool
    {
        return $this->status === self::STATUS_PAYMENT_REVIEW;
    }

    public function isExpired(): bool
    {
        return $this->status === self::STATUS_EXPIRED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isRefunded(): bool
    {
        return $this->status === self::STATUS_REFUNDED;
    }

    public function reservationHasLapsed(): bool
    {
        return $this->stock_reserved_until !== null
            && $this->stock_reserved_until->isPast();
    }

    public function statusLabel(): string
    {
        return self::statusLabelFor((string) $this->status);
    }

    public static function statusLabelFor(string $status): string
    {
        return match ($status) {
            self::STATUS_PENDING_PAYMENT => 'Awaiting payment',
            self::STATUS_PAID => 'Paid',
            self::STATUS_PROCESSING => 'Processing',
            self::STATUS_DISPATCHED => 'Dispatched',
            self::STATUS_DELIVERED => 'Delivered',
            self::STATUS_PAYMENT_REVIEW => 'Payment under review',
            self::STATUS_EXPIRED => 'Reservation expired',
            self::STATUS_CANCELLED => 'Cancelled',
            self::STATUS_REFUNDED => 'Refunded',
            default => ucfirst(str_replace('_', ' ', $status)),
        };
    }

    public static function statusOptions(): array
    {
        return [
            self::STATUS_PENDING_PAYMENT,
            self::STATUS_PAID,
            self::STATUS_PROCESSING,
            self::STATUS_DISPATCHED,
            self::STATUS_DELIVERED,
            self::STATUS_PAYMENT_REVIEW,
            self::STATUS_EXPIRED,
            self::STATUS_CANCELLED,
            self::STATUS_REFUNDED,
        ];
    }
}
