<?php

namespace App\Models;

use App\Support\CatalogueMedia;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'parent_id',
    'name',
    'slug',
    'description',
    'image_path',
    'meta_title',
    'meta_description',
    'position',
    'is_active',
])]
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position')->orderBy('id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeRoots(Builder $query): Builder
    {
        return $query->whereNull('parent_id')->orderBy('position')->orderBy('id');
    }

    public function isRoot(): bool
    {
        return $this->parent_id === null;
    }

    /**
     * @return list<string>
     */
    public function pathSlugs(): array
    {
        $slugs = [$this->slug];

        if ($this->parent_id !== null) {
            $parent = $this->relationLoaded('parent') ? $this->parent : $this->parent()->first();

            if ($parent !== null) {
                $slugs = [...$parent->pathSlugs(), ...$slugs];
            }
        }

        return $slugs;
    }

    public function urlPath(): string
    {
        return '/shop/'.implode('/', $this->pathSlugs());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function image(): ?array
    {
        if (! $this->image_path) {
            return null;
        }

        return [
            ...CatalogueMedia::derivatives($this->image_path),
            'alt' => $this->name,
        ];
    }
}
