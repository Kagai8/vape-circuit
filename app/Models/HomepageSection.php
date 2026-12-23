<?php

namespace App\Models;

use App\Services\Content\ContentCache;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'type',
    'title',
    'subtitle',
    'body',
    'image_path',
    'image_original_path',
    'image_width',
    'image_height',
    'image_alt',
    'cta_label',
    'cta_href',
    'settings',
    'is_active',
    'starts_at',
    'ends_at',
    'sort_order',
])]
class HomepageSection extends Model
{
    public const TYPES = [
        'hero' => 'Hero',
        'featured_categories' => 'Featured categories',
        'featured_products' => 'Featured products',
        'promotion' => 'Promotion',
        'rich_text' => 'Rich text',
        'trust_strip' => 'Trust strip',
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'sort_order' => 'integer',
            'image_width' => 'integer',
            'image_height' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => ContentCache::flush());
        static::deleted(fn () => ContentCache::flush());
    }

    public function items(): HasMany
    {
        return $this->hasMany(HomepageSectionItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function isScheduledVisible(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $now = now();

        if ($this->starts_at !== null && $this->starts_at->isFuture()) {
            return false;
        }

        if ($this->ends_at !== null && $this->ends_at->isPast()) {
            return false;
        }

        return true;
    }
}
