<?php

namespace App\Models;

use App\Support\CatalogueMedia;
use Database\Factories\ProductImageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'product_id',
    'path',
    'original_path',
    'alt_text',
    'width',
    'height',
    'position',
    'is_primary',
    'source_url',
])]
class ProductImage extends Model
{
    /** @use HasFactory<ProductImageFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'position' => 'integer',
            'is_primary' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return list<string>
     */
    public function derivativePaths(): array
    {
        $paths = [$this->original_path];

        foreach (CatalogueMedia::widths() as $width) {
            $paths[] = CatalogueMedia::derivativePath($this->path, $width, 'jpg');
            $paths[] = CatalogueMedia::derivativePath($this->path, $width, 'webp');
        }

        return array_values(array_unique($paths));
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'id' => $this->id,
            'alt' => $this->alt_text,
            'width' => $this->width,
            'height' => $this->height,
            'is_primary' => $this->is_primary,
            'position' => $this->position,
            ...CatalogueMedia::derivatives($this->path),
        ];
    }
}
