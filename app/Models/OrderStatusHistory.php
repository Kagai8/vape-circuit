<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'order_id',
    'from_status',
    'to_status',
    'reason',
    'note',
    'source',
    'user_id',
])]
class OrderStatusHistory extends Model
{
    public const SOURCE_SYSTEM = 'system';

    public const SOURCE_CHECKOUT = 'checkout';

    public const SOURCE_CALLBACK = 'callback';

    public const SOURCE_WEBHOOK = 'webhook';

    public const SOURCE_ADMIN = 'admin';

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reasonLabel(): string
    {
        return match ($this->reason) {
            'order_placed' => 'Order placed',
            'payment_confirmed' => 'Payment confirmed',
            'payment_mismatch' => 'Payment flagged for review',
            'late_payment_reserved' => 'Late payment — stock re-reserved',
            'late_payment_stock_unavailable' => 'Late payment — stock unavailable',
            'double_payment_detected' => 'Duplicate payment detected',
            'reservation_expired' => 'Reservation expired',
            'manual_cancel' => 'Cancelled by admin',
            'manual_status_update' => 'Status updated by admin',
            'refund_recorded' => 'Full refund recorded',
            'partial_refund_recorded' => 'Partial refund recorded',
            default => ucfirst(str_replace('_', ' ', (string) $this->reason)),
        };
    }
}
