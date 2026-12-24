<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Fillable([
    'category_id',
    'name',
    'slug',
    'short_description',
    'description',
    'status',
    'is_featured',
    'meta_title',
    'meta_description',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    /**
     * @var list<string>
     */
    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_PUBLISHED];

    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (Product $product): void {
            if ($product->wasChanged(['name', 'short_description', 'description'])) {
                $product->refreshSearchVector();
            }

            if ($product->wasChanged('slug')) {
                $oldSlug = $product->getOriginal('slug');

                if (is_string($oldSlug) && $oldSlug !== '' && $oldSlug !== $product->slug) {
                    Redirect::record("/products/{$oldSlug}", "/products/{$product->slug}");
                }
            }
        });

        static::deleted(function (Product $product): void {
            Redirect::query()->where('new_path', "/products/{$product->slug}")->delete();
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('position')->orderBy('id');
    }

    public function activeVariants(): HasMany
    {
        return $this->variants()->where('is_active', true);
    }

    public function optionGroups(): HasMany
    {
        return $this->hasMany(ProductOptionGroup::class)->orderBy('position')->orderBy('id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)
            ->orderByDesc('is_primary')
            ->orderBy('position')
            ->orderBy('id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function attributeValues(): HasMany
    {
        return $this->hasMany(ProductAttributeValue::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->published()
            ->whereHas('category', function (Builder $category): void {
                $category->where('is_active', true)->where(function (Builder $parent): void {
                    $parent->whereNull('parent_id')
                        ->orWhereHas('parent', fn (Builder $p) => $p->where('is_active', true));
                });
            })
            ->whereHas('activeVariants');
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    public function urlPath(): string
    {
        return '/products/'.$this->slug;
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function defaultVariant(): ?ProductVariant
    {
        $variants = $this->relationLoaded('variants') ? $this->variants : $this->variants()->get();

        return $variants->firstWhere('is_active', true) ?? $variants->first();
    }

    public function attributeValue(string $slug): ?string
    {
        $values = $this->relationLoaded('attributeValues') ? $this->attributeValues : $this->attributeValues()->with('attribute')->get();
        $match = $values->first(fn (ProductAttributeValue $value) => $value->attribute?->slug === $slug);

        if ($match === null) {
            return null;
        }

        return match ($match->attribute->type) {
            Attribute::TYPE_BOOLEAN => $match->boolean_value ? 'Yes' : 'No',
            Attribute::TYPE_NUMBER => $match->numeric_value !== null ? rtrim(rtrim((string) $match->numeric_value, '0'), '.') : null,
            default => $match->value,
        };
    }

    public function refreshSearchVector(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $skus = ProductVariant::query()
            ->where('product_id', $this->id)
            ->orderBy('id')
            ->pluck('sku')
            ->implode(' ');

        $text = trim(implode(' ', array_filter([
            $this->name,
            $this->short_description,
            strip_tags((string) $this->description),
            $skus,
        ])));

        DB::statement("UPDATE products SET search_vector = to_tsvector('simple', ?) WHERE id = ?", [$text, $this->id]);
    }

    public static function rebuildSearchVector(int $productId): void
    {
        $product = static::query()->find($productId);

        $product?->refreshSearchVector();
    }
}
