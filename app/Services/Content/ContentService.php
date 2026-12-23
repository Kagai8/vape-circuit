<?php

namespace App\Services\Content;

use App\Models\Category;
use App\Models\HomepageSection;
use App\Models\HomepageSectionItem;
use App\Models\Page;
use App\Models\Product;
use App\Services\Settings\StoreSettings;
use App\Support\CatalogueMedia;
use App\Support\Kes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ContentService
{
    public function __construct(private readonly StoreSettings $settings) {}

    public static function sanitizeMarkdown(?string $markdown): string
    {
        $text = trim((string) $markdown);

        if ($text === '') {
            return '';
        }

        return Str::markdown($text, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 10,
        ]);
    }

    public static function safeHref(?string $href): ?string
    {
        $value = trim((string) $href);

        if ($value === '') {
            return null;
        }

        if (preg_match('/^(https?:\\/\\/|\\/(?!\\/)|#|mailto:|tel:)/i', $value) === 1) {
            return $value;
        }

        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $value) === 1) {
            return null;
        }

        return null;
    }

    public function mediaUrl(?string $path): ?string
    {
        $value = trim((string) $path);

        if ($value === '') {
            return null;
        }

        if (preg_match('/^(https?:\\/\\/|\\/)/i', $value) === 1) {
            return $value;
        }

        return CatalogueMedia::derivatives($value)['jpeg'];
    }

    /**
     * @return array{image: ?string, image_webp: ?string, image_srcset: ?string, image_webp_srcset: ?string, image_width: ?int, image_height: ?int}
     */
    private function mediaFields(?string $path, ?int $width = null, ?int $height = null): array
    {
        $value = trim((string) $path);

        if ($value === '') {
            return [
                'image' => null,
                'image_webp' => null,
                'image_srcset' => null,
                'image_webp_srcset' => null,
                'image_width' => null,
                'image_height' => null,
            ];
        }

        if (preg_match('/^(https?:\/\/|\/)/i', $value) === 1) {
            if ($width === null && $height === null && str_starts_with($value, '/') && ! str_starts_with($value, '//')) {
                $local = public_path(ltrim($value, '/'));

                if (is_file($local)) {
                    $size = @getimagesize($local);

                    if ($size !== false) {
                        $width = (int) $size[0];
                        $height = (int) $size[1];
                    }
                }
            }

            return [
                'image' => $value,
                'image_webp' => null,
                'image_srcset' => null,
                'image_webp_srcset' => null,
                'image_width' => $width,
                'image_height' => $height,
            ];
        }

        $derivatives = CatalogueMedia::derivatives($value);

        return [
            'image' => $derivatives['jpeg'],
            'image_webp' => $derivatives['webp'],
            'image_srcset' => $derivatives['jpeg_srcset'],
            'image_webp_srcset' => $derivatives['webp_srcset'],
            'image_width' => $width,
            'image_height' => $height,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function homepageSections(): array
    {
        $sections = Cache::rememberForever(ContentCache::KEY_SECTIONS, function (): array {
            return HomepageSection::query()
                ->where('is_active', true)
                ->with(['items' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('id')])
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn (HomepageSection $section): array => $this->presentSection($section))
                ->values()
                ->all();
        });

        $now = now();

        return array_values(array_filter($sections, function (array $section) use ($now): bool {
            if ($section['starts_at'] !== null && CarbonImmutable::parse($section['starts_at'])->greaterThan($now)) {
                return false;
            }

            if ($section['ends_at'] !== null && CarbonImmutable::parse($section['ends_at'])->lessThan($now)) {
                return false;
            }

            return true;
        }));
    }

    /**
     * Preview payload for admins: includes inactive and out-of-schedule sections.
     *
     * @return array<int, array<string, mixed>>
     */
    public function homepagePreviewSections(): array
    {
        return HomepageSection::query()
            ->with(['items' => fn ($query) => $query->orderBy('sort_order')->orderBy('id')])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (HomepageSection $section): array {
                $now = now();

                return [
                    ...$this->presentSection($section),
                    'is_active' => (bool) $section->is_active,
                    'is_live' => (bool) $section->is_active
                        && ($section->starts_at === null || ! $section->starts_at->greaterThan($now))
                        && ($section->ends_at === null || ! $section->ends_at->lessThan($now)),
                    'starts_at_label' => $section->starts_at?->timezone(config('app.timezone'))->format('j M Y, g:ia'),
                    'ends_at_label' => $section->ends_at?->timezone(config('app.timezone'))->format('j M Y, g:ia'),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function presentSection(HomepageSection $section): array
    {
        $settings = is_array($section->settings) ? $section->settings : [];
        $items = $section->items->map(fn (HomepageSectionItem $item): array => $this->presentItem($item))->values()->all();

        return [
            'id' => $section->id,
            'type' => $section->type,
            'type_label' => HomepageSection::TYPES[$section->type] ?? ucfirst($section->type),
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'body' => $section->body,
            'body_html' => self::sanitizeMarkdown($section->body),
            ...$this->mediaFields($section->image_path, $section->image_width, $section->image_height),
            'image_alt' => $section->image_alt,
            'cta_label' => $section->cta_label,
            'cta_href' => self::safeHref($section->cta_href),
            'secondary_label' => isset($settings['secondary_label']) ? (string) $settings['secondary_label'] : null,
            'secondary_href' => self::safeHref($settings['secondary_href'] ?? null),
            'note' => isset($settings['note']) ? (string) $settings['note'] : null,
            'highlight' => isset($settings['highlight']) ? (string) $settings['highlight'] : null,
            'limit' => isset($settings['limit']) ? max(1, min(12, (int) $settings['limit'])) : 4,
            'starts_at' => $section->starts_at?->toIso8601String(),
            'ends_at' => $section->ends_at?->toIso8601String(),
            'items' => $items,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentItem(HomepageSectionItem $item): array
    {
        $product = null;
        $category = null;

        if ($item->product_id !== null) {
            $product = Product::query()
                ->visible()
                ->with(['category', 'images'])
                ->withMin('activeVariants as min_price', 'price')
                ->find($item->product_id);
        }

        if ($item->category_id !== null) {
            $category = Category::query()->where('is_active', true)->find($item->category_id);

            if ($category !== null && $category->parent_id !== null && ! $category->parent?->is_active) {
                $category = null;
            }
        }

        $imageFields = $this->mediaFields($item->image_path, $item->image_width, $item->image_height);
        $imageAlt = $item->image_alt;

        if ($imageFields['image'] === null && $product !== null) {
            $productImage = $product->images->first();

            if ($productImage !== null) {
                $payload = $productImage->payload();
                $imageFields = [
                    'image' => $payload['jpeg'],
                    'image_webp' => $payload['webp'],
                    'image_srcset' => $payload['jpeg_srcset'],
                    'image_webp_srcset' => $payload['webp_srcset'],
                    'image_width' => $payload['width'],
                    'image_height' => $payload['height'],
                ];
            } else {
                $imageFields = $this->mediaFields('/images/storefront/by-product1.jpg');
            }

            $imageAlt = $imageAlt ?: ($productImage?->alt_text ?: $product->name);
        }

        if ($imageFields['image'] === null && $category !== null) {
            $categoryImage = $category->image();

            if ($categoryImage !== null) {
                $imageFields = [
                    'image' => $categoryImage['jpeg'],
                    'image_webp' => $categoryImage['webp'],
                    'image_srcset' => $categoryImage['jpeg_srcset'],
                    'image_webp_srcset' => $categoryImage['webp_srcset'],
                    'image_width' => null,
                    'image_height' => null,
                ];
            } else {
                $imageFields = $this->mediaFields('/images/storefront/by-rda.jpg');
            }

            $imageAlt = $imageAlt ?: ($categoryImage['alt'] ?? $category->name);
        }

        $title = $item->title ?: $product?->name ?: $category?->name;
        $href = self::safeHref($item->href)
            ?? $product?->urlPath()
            ?? $category?->urlPath();

        $subtitle = $item->subtitle;

        if ($subtitle === null && $product !== null) {
            $subtitle = Str::limit($product->short_description ?: 'On the shelf now', 60);
        }

        if ($subtitle === null && $category !== null) {
            $subtitle = $category->description;
        }

        return [
            'id' => $item->id,
            'title' => $title,
            'subtitle' => $subtitle,
            'body' => $item->body,
            'body_html' => self::sanitizeMarkdown($item->body),
            'href' => $href,
            ...$imageFields,
            'image_alt' => $imageAlt,
            'tag' => $product?->category?->name ?? ($category?->parent?->name ?? 'Vape Circuit'),
            'price' => $product !== null ? Kes::format((float) ($product->min_price ?? 0)) : null,
        ];
    }

    /**
     * @return array{header: array<int, array{label: string, href: string}>, footer: array<int, array{label: string, href: string}>, pages: array<int, array{label: string, href: string}>}
     */
    public function navigation(): array
    {
        return Cache::rememberForever(ContentCache::KEY_NAVIGATION, function (): array {
            $pages = Page::query()
                ->published()
                ->where(function ($query): void {
                    $query->where('show_in_header', true)->orWhere('show_in_footer', true);
                })
                ->orderBy('title')
                ->get(['title', 'slug', 'show_in_header', 'show_in_footer']);

            $visible = function (string $location): array {
                $links = [];

                foreach ($this->settings->navigationLinks($location) as $link) {
                    if (! $link['visible']) {
                        continue;
                    }

                    $href = self::safeHref($link['href']);

                    if ($href !== null) {
                        $links[] = ['label' => $link['label'], 'href' => $href];
                    }
                }

                return $links;
            };

            $header = $visible('header');
            $footer = $visible('footer');

            foreach ($pages as $page) {
                $entry = ['label' => $page->title, 'href' => $page->urlPath()];

                if ($page->show_in_header && ! $this->containsHref($header, $entry['href'])) {
                    $header[] = $entry;
                }

                if ($page->show_in_footer && ! $this->containsHref($footer, $entry['href'])) {
                    $footer[] = $entry;
                }
            }

            return [
                'header' => $header,
                'footer' => $footer,
                'pages' => $pages->filter(fn (Page $page): bool => $page->show_in_footer)
                    ->map(fn (Page $page): array => ['label' => $page->title, 'href' => $page->urlPath()])
                    ->values()
                    ->all(),
            ];
        });
    }

    /**
     * @param  array<int, array{label: string, href: string}>  $links
     */
    private function containsHref(array $links, string $href): bool
    {
        foreach ($links as $link) {
            if ($link['href'] === $href) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{text: string, href: string|null}|null
     */
    public function announcement(): ?array
    {
        $announcement = Cache::rememberForever(ContentCache::KEY_ANNOUNCEMENT, function (): array {
            $value = $this->settings->announcement();

            if (! $value['active']) {
                return ['active' => false, 'text' => '', 'href' => null];
            }

            return [
                'active' => true,
                'text' => $value['text'],
                'href' => self::safeHref($value['href']),
            ];
        });

        if (! $announcement['active']) {
            return null;
        }

        return [
            'text' => $announcement['text'],
            'href' => $announcement['href'],
        ];
    }

    /**
     * @return array<int, array{network: string, label: string, href: string}>
     */
    public function social(): array
    {
        return Cache::rememberForever(ContentCache::KEY_SOCIAL, function (): array {
            $labels = [
                'instagram' => 'Instagram',
                'facebook' => 'Facebook',
                'tiktok' => 'TikTok',
                'x' => 'X',
                'youtube' => 'YouTube',
            ];

            $links = [];

            foreach ($this->settings->social() as $network => $href) {
                if ($href === null || preg_match('/^https?:\\/\\//i', $href) !== 1) {
                    continue;
                }

                $links[] = [
                    'network' => $network,
                    'label' => $labels[$network] ?? ucfirst($network),
                    'href' => $href,
                ];
            }

            return $links;
        });
    }

    /**
     * @return array{title: string, description: string, ga4_id: string, gsc_verification: string}
     */
    public function seo(): array
    {
        return Cache::rememberForever(ContentCache::KEY_SEO, fn (): array => $this->settings->seo());
    }
}
