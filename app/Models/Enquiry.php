<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'email',
    'phone',
    'subject',
    'message',
    'status',
    'replied_at',
    'replied_by_id',
    'reply_body',
])]
class Enquiry extends Model
{
    public const STATUS_NEW = 'new';

    public const STATUS_REPLIED = 'replied';

    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [
        self::STATUS_NEW,
        self::STATUS_REPLIED,
        self::STATUS_CLOSED,
    ];

    protected function casts(): array
    {
        return [
            'replied_at' => 'datetime',
        ];
    }

    public function replies(): HasMany
    {
        return $this->hasMany(EnquiryReply::class)->orderBy('id');
    }

    public function repliedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replied_by_id');
    }

    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        return $status !== null && $status !== '' ? $query->where('status', $status) : $query;
    }

    public static function statusLabelFor(string $status): string
    {
        return match ($status) {
            self::STATUS_NEW => 'New',
            self::STATUS_REPLIED => 'Replied',
            self::STATUS_CLOSED => 'Closed',
            default => ucfirst($status),
        };
    }
}
