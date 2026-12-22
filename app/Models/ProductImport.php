<?php

namespace App\Models;

use Database\Factories\ProductImportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'filename',
    'disk_path',
    'mode',
    'status',
    'total_rows',
    'product_count',
    'created_count',
    'updated_count',
    'failed_count',
    'errors_count',
    'started_at',
    'finished_at',
])]
class ProductImport extends Model
{
    /** @use HasFactory<ProductImportFactory> */
    use HasFactory;

    public const MODE_CREATE_ONLY = 'create_only';

    public const MODE_UPSERT = 'upsert';

    public const STATUS_INVALID = 'invalid';

    public const STATUS_PREVIEWED = 'previewed';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_COMPLETED_WITH_ERRORS = 'completed_with_errors';

    public const STATUS_FAILED = 'failed';

    protected function casts(): array
    {
        return [
            'total_rows' => 'integer',
            'product_count' => 'integer',
            'created_count' => 'integer',
            'updated_count' => 'integer',
            'failed_count' => 'integer',
            'errors_count' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function errors(): HasMany
    {
        return $this->hasMany(ProductImportError::class)->orderBy('row_number')->orderBy('id');
    }

    public function isRunnable(): bool
    {
        return $this->status === self::STATUS_PREVIEWED;
    }
}
