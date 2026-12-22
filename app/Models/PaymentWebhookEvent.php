<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'provider',
    'event_id',
    'event_type',
    'reference',
    'payload',
    'status',
    'note',
    'payment_id',
    'received_at',
    'processed_at',
])]
class PaymentWebhookEvent extends Model
{
    public const STATUS_RECEIVED = 'received';

    public const STATUS_PROCESSED = 'processed';

    public const STATUS_DUPLICATE = 'duplicate';

    public const STATUS_FLAGGED = 'flagged';

    public const STATUS_IGNORED = 'ignored';

    public const STATUS_FAILED = 'failed';

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function isFinal(): bool
    {
        return in_array($this->status, [
            self::STATUS_PROCESSED,
            self::STATUS_DUPLICATE,
            self::STATUS_FLAGGED,
            self::STATUS_IGNORED,
        ], true);
    }
}
