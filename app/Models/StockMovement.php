<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'product_variant_id',
    'user_id',
    'quantity',
    'stock_after',
    'reason',
    'note',
])]
class StockMovement extends Model
{
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'stock_after' => 'integer',
        ];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(
        ProductVariant $variant,
        int $delta,
        string $reason,
        ?int $userId = null,
        ?string $note = null,
    ): self {
        return $variant->stockMovements()->create([
            'user_id' => $userId,
            'quantity' => $delta,
            'stock_after' => $variant->stock,
            'reason' => $reason,
            'note' => $note,
        ]);
    }
}
