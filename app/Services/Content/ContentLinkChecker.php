<?php

namespace App\Services\Content;

use App\Models\Category;
use App\Models\HomepageSection;
use App\Models\Page;
use App\Models\Product;
use App\Services\Settings\StoreSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ContentLinkChecker
{
    public function __construct(private readonly StoreSettings $settings) {}

    /**
     * @return array{items: list<array<string, mixed>>, counts: array{total: int, ok: int, broken: int, external: int}, checked_at_label: string}
     */
    public function report(): array
    {
        $items = [];

        foreach (Page::query()->orderBy('title')->get() as $page) {
            $this->collectFromMarkdown($items, $page->body, "Page: {$page->title}", $page->urlPath());

            foreach ($this->markdownLinks((string) $page->body) as $href) {
                $this->add($items, "Page: {$page->title}", 'Body link', $href, $page->urlPath());
            }
        }

        foreach (HomepageSection::query()->with(['items' => fn ($query) => $query->orderBy('sort_order')->orderBy('id')])->orderBy('sort_order')->orderBy('id')->get() as $section) {
            $label = 'Homepage: '.($section->title ?: (HomepageSection::TYPES[$section->type] ?? ucfirst($section->type)));
            $source = 'Homepage section';

            foreach ([$section->cta_href, $section->secondary_href, is_array($section->settings) ? ($section->settings['secondary_href'] ?? null) : null] as $href) {
                if (is_string($href) && trim($href) !== '') {
                    $this->add($items, $label, $section->cta_label ?: 'Section CTA', trim($href), route('admin.content.homepage.index'));
                }
            }

            foreach ($this->markdownLinks((string) $section->body) as $href) {
                $this->add($items, $label, 'Section body link', $href, route('admin.content.homepage.index'));
            }

            foreach ($section->items as $item) {
                $itemLabel = $label.' · '.($item->title ?: 'Item');
                $trimmed = trim((string) $item->href);

                if ($trimmed !== '') {
                    $this->add($items, $itemLabel, 'Item link', $trimmed, route('admin.content.homepage.index'));
                }

                foreach ($this->markdownLinks((string) $item->body) as $href) {
                    $this->add($items, $itemLabel, 'Item body link', $href, route('admin.content.homepage.index'));
                }
            }
        }

        foreach (['header', 'footer'] as $location) {
            foreach ($this->settings->navigationLinks($location) as $link) {
                $this->add($items, 'Navigation ('.$location.')', $link['label'], $link['href'], route('admin.content.navigation'));
            }
        }

        $announcement = $this->settings->announcement();

        if ($announcement['href'] !== null && $announcement['href'] !== '') {
            $this->add($items, 'Announcement bar', $announcement['text'], $announcement['href'], route('admin.content.navigation'));
        }

        $counts = ['total' => count($items), 'ok' => 0, 'broken' => 0, 'external' => 0];

        foreach ($items as $item) {
            $counts[$item['status']]++;
        }

        return [
            'items' => $items,
            'counts' => $counts,
            'checked_at_label' => now()->timezone(config('app.timezone'))->format('j M Y, g:ia'),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function collectFromMarkdown(array &$items, ?string $markdown, string $source, string $sourceUrl): void
    {
        // Markdown links are handled separately with labels in report().
    }

    /**
     * @return list<string>
     */
    private function markdownLinks(string $markdown): array
    {
        preg_match_all('/(?<!!)\[[^\]]*\]\(([^)\s]+)(?:\s+"[^"]*")?\)/', $markdown, $matches);

        return array_values(array_unique(array_filter(array_map(
            fn (string $href): string => trim(html_entity_decode($href)),
            $matches[1] ?? [],
        ), fn (string $href): bool => $href !== '')));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function add(array &$items, string $source, string $label, string $href, string $sourceUrl): void
    {
        $href = trim($href);

        if ($href === '' || str_starts_with($href, '#') || preg_match('/^(mailto|tel):/i', $href) === 1) {
            return;
        }

        if (preg_match('/^https?:\/\//i', $href) === 1) {
            $host = parse_url($href, PHP_URL_HOST) ?: '';
            $siteHost = parse_url((string) config('app.url'), PHP_URL_HOST) ?: '';

            if ($host !== '' && $siteHost !== '' && strcasecmp($host, $siteHost) === 0) {
                $path = parse_url($href, PHP_URL_PATH) ?: '/';
                $query = parse_url($href, PHP_URL_QUERY);
                $href = $path.($query ? '?'.$query : '');
            } else {
                $items[] = $this->entry($source, $label, $href, 'external', 'External link — verify manually.', $sourceUrl);

                return;
            }
        }

        if (! str_starts_with($href, '/') || str_starts_with($href, '//')) {
            $items[] = $this->entry($source, $label, $href, 'broken', 'Unsupported or unsafe link format.', $sourceUrl);

            return;
        }

        [$status, $reason] = $this->checkInternal($href);
        $items[] = $this->entry($source, $label, $href, $status, $reason, $sourceUrl);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function checkInternal(string $href): array
    {
        $path = parse_url($href, PHP_URL_PATH) ?: '/';
        $path = '/'.ltrim(rawurldecode($path), '/');
        $segments = array_values(array_filter(explode('/', $path), fn (string $segment): bool => $segment !== ''));

        if ($path === '/' || in_array($path, [
            '/shop', '/cart', '/checkout', '/contact', '/login', '/register', '/forgot-password',
            '/account', '/sitemap.xml', '/robots.txt', '/up',
        ], true)) {
            return ['ok', 'Valid storefront route.'];
        }

        if (($segments[0] ?? null) === 'products' && count($segments) === 2) {
            $exists = Product::query()->visible()->where('slug', $segments[1])->exists();

            return $exists ? ['ok', 'Published product found.'] : ['broken', 'No published product has this slug.'];
        }

        if (($segments[0] ?? null) === 'pages' && count($segments) === 2) {
            $exists = Page::query()->published()->where('slug', $segments[1])->exists();

            return $exists ? ['ok', 'Published page found.'] : ['broken', 'No published page has this slug.'];
        }

        if (($segments[0] ?? null) === 'shop' && count($segments) >= 2 && count($segments) <= 3) {
            if (count($segments) === 2) {
                $exists = Category::query()
                    ->where('is_active', true)
                    ->whereNull('parent_id')
                    ->where('slug', $segments[1])
                    ->exists();
            } else {
                $exists = Category::query()
                    ->where('is_active', true)
                    ->where('slug', $segments[2])
                    ->whereHas('parent', fn ($query) => $query->where('is_active', true)->where('slug', $segments[1]))
                    ->exists();
            }

            return $exists ? ['ok', 'Active category found.'] : ['broken', 'Category not found or inactive.'];
        }

        if (($segments[0] ?? null) === 'media' && count($segments) >= 2) {
            $mediaPath = implode('/', array_slice($segments, 1));
            $exists = Storage::disk('public')->exists($mediaPath) || is_file(storage_path('app/public/'.$mediaPath));

            return $exists ? ['ok', 'Media file found.'] : ['broken', 'Media file is missing.'];
        }

        if (in_array($segments[0] ?? null, ['images', 'assets'], true)) {
            $exists = is_file(public_path(ltrim($path, '/')));

            return $exists ? ['ok', 'Static file found.'] : ['broken', 'Static file is missing.'];
        }

        try {
            Route::getRoutes()->match(Request::create($path, 'GET'));

            return ['ok', 'Valid route.'];
        } catch (NotFoundHttpException) {
            return ['broken', 'No route matches this path.'];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(string $source, string $label, string $href, string $status, string $reason, string $sourceUrl): array
    {
        return [
            'source' => $source,
            'label' => $label,
            'href' => $href,
            'status' => $status,
            'reason' => $reason,
            'source_url' => $sourceUrl,
        ];
    }
}
