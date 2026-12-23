<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'campaign_id',
    'order_id',
    'user_id',
    'phone',
    'message',
    'kind',
    'provider',
    'status',
    'segments',
    'provider_message_id',
    'provider_status',
    'error',
    'sent_at',
])]
class SmsMessage extends Model
{
    public const KIND_TRANSACTIONAL = 'transactional';

    public const KIND_TEST = 'test';

    public const KIND_CAMPAIGN = 'campaign';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    protected function casts(): array
    {
        return [
            'segments' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(SmsCampaign::class, 'campaign_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function kindLabelFor(string $kind): string
    {
        return match ($kind) {
            self::KIND_TRANSACTIONAL => 'Order notification',
            self::KIND_TEST => 'Test message',
            self::KIND_CAMPAIGN => 'Offer campaign',
            default => ucfirst($kind),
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
