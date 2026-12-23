<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'order_id',
    'channel',
    'kind',
    'recipient',
    'subject',
    'body',
    'status',
    'error',
    'sent_at',
])]
class OrderCommunication extends Model
{
    public const CHANNEL_EMAIL = 'email';

    public const CHANNEL_SMS = 'sms';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public static function kindLabelFor(string $kind): string
    {
        return match ($kind) {
            'order_received' => 'Order received',
            'payment_confirmed' => 'Payment confirmed',
            'status_update' => 'Status update',
            'order_status' => 'Order status',
            'order_placed' => 'Order received',
            'test' => 'Test message',
            'campaign' => 'Offer campaign',
            'transactional' => 'Order notification',
            default => ucfirst(str_replace('_', ' ', $kind)),
        };
    }

    public static function statusLabelFor(string $status): string
    {
        return match ($status) {
            self::STATUS_QUEUED => 'Queued',
            self::STATUS_SENT => 'Sent',
            self::STATUS_FAILED => 'Failed',
            default => ucfirst($status),
        };
    }
}
