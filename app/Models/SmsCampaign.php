<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'template_id',
    'segment',
    'title',
    'message',
    'audience',
    'status',
    'total_recipients',
    'sent_count',
    'failed_count',
    'scheduled_at',
    'queued_at',
    'completed_at',
])]
class SmsCampaign extends Model
{
    public const AUDIENCE_CUSTOMERS = 'customers';

    public const AUDIENCE_MANUAL = 'manual';

    public const AUDIENCE_SELECTED = 'selected';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENDING = 'sending';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SCHEDULED = 'scheduled';

    public const SEGMENTS = [
        'all' => 'All past customers',
        'inactive_30' => 'Inactive 30+ days',
        'inactive_60' => 'Inactive 60+ days',
        'inactive_90' => 'Inactive 90+ days',
        'e-liquid_buyers' => 'Bought e-liquids',
        'device_buyers' => 'Bought devices',
    ];

    protected function casts(): array
    {
        return [
            'total_recipients' => 'integer',
            'sent_count' => 'integer',
            'failed_count' => 'integer',
            'scheduled_at' => 'datetime',
            'queued_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(SmsTemplate::class, 'template_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SmsMessage::class, 'campaign_id')->orderBy('id');
    }

    public static function statusLabelFor(string $status): string
    {
        return match ($status) {
            self::STATUS_QUEUED => 'Queued',
            self::STATUS_SENDING => 'Sending',
            self::STATUS_COMPLETED => 'Completed',
            self::STATUS_FAILED => 'Failed',
            self::STATUS_SCHEDULED => 'Scheduled',
            default => ucfirst($status),
        };
    }

    public static function segmentLabelFor(?string $segment): string
    {
        return self::SEGMENTS[$segment ?? 'all'] ?? ucfirst((string) $segment);
    }

    public static function audienceLabelFor(string $audience): string
    {
        return match ($audience) {
            self::AUDIENCE_CUSTOMERS => 'Past customers',
            self::AUDIENCE_MANUAL => 'Manual list',
            self::AUDIENCE_SELECTED => 'Selected customers',
            default => ucfirst($audience),
        };
    }
}
