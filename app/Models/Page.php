<?php

namespace App\Models;

use App\Services\Content\ContentCache;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable([
    'title',
    'slug',
    'summary',
    'body',
    'meta_title',
    'meta_description',
    'is_published',
    'show_in_header',
    'show_in_footer',
    'published_at',
])]
class Page extends Model
{
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'show_in_header' => 'boolean',
            'show_in_footer' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (Page $page): void {
            if ($page->wasChanged('slug')) {
                $oldSlug = $page->getOriginal('slug');

                if (is_string($oldSlug) && $oldSlug !== '' && $oldSlug !== $page->slug) {
                    Redirect::record("/pages/{$oldSlug}", "/pages/{$page->slug}", 301);
                }
            }

            ContentCache::flush();
        });

        static::deleted(function (Page $page): void {
            Redirect::query()->where('new_path', "/pages/{$page->slug}")->delete();
            ContentCache::flush();
        });
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true)
            ->where(function (Builder $inner): void {
                $inner->whereNull('published_at')->orWhere('published_at', '<=', now());
            });
    }

    public function urlPath(): string
    {
        return '/pages/'.$this->slug;
    }

    public function isPublished(): bool
    {
        return $this->is_published
            && ($this->published_at === null || $this->published_at->isPast());
    }

    public function metaTitle(): string
    {
        return $this->meta_title ?: $this->title;
    }

    public function metaDescription(): string
    {
        return $this->meta_description
            ?: ($this->summary ?: str(Str::limit(strip_tags((string) $this->body), 155))->toString());
    }
}
