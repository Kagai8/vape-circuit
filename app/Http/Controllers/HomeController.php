<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\Catalogue\CatalogueSeo;
use App\Services\Content\ContentService;
use App\Support\Kes;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(ContentService $content): Response
    {
        return Inertia::render('Home', [
            'brand' => $this->brand(),
            'featured' => $this->featuredProducts(),
            'sections' => $content->homepageSections(),
            'seo' => CatalogueSeo::home(),
        ]);
    }

    public function preview(ContentService $content): Response
    {
        $seo = CatalogueSeo::home();
        $seo['noindex'] = true;

        return Inertia::render('Home', [
            'brand' => $this->brand(),
            'featured' => $this->featuredProducts(),
            'sections' => $content->homepagePreviewSections(),
            'seo' => $seo,
            'preview' => [
                'title' => 'Homepage preview',
                'note' => 'Draft view — includes inactive and scheduled sections with their current state. Nothing here is visible to customers until the section is active and within schedule.',
                'back_url' => route('admin.content.homepage.index'),
                'back_label' => 'Back to homepage editor',
                'live_url' => '/',
            ],
        ]);
    }

    /**
     * @return array{name: string, tagline: string}
     */
    private function brand(): array
    {
        return [
            'name' => config('app.name', 'Vape Circuit'),
            'tagline' => 'Premium vapes, pods and e-liquids, delivered.',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function featuredProducts(): array
    {
        return Product::query()
            ->visible()
            ->featured()
            ->with(['category.parent', 'images'])
            ->withMin('activeVariants as min_price', 'price')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(4)
            ->get()
            ->map(function (Product $product): array {
                $image = $product->images->first();
                $payload = $image?->payload();

                return [
                    'name' => $product->name,
                    'tag' => $product->category?->name ?? 'Vape Circuit',
                    'price' => Kes::format($product->min_price ?? 0),
                    'subtitle' => Str::limit($product->short_description ?: 'On the shelf now', 60),
                    'image' => $payload['jpeg'] ?? '/images/storefront/by-product1.jpg',
                    'image_webp' => $payload['webp'] ?? null,
                    'image_srcset' => $payload['jpeg_srcset'] ?? null,
                    'image_webp_srcset' => $payload['webp_srcset'] ?? null,
                    'image_width' => $payload['width'] ?? null,
                    'image_height' => $payload['height'] ?? null,
                    'imageAlt' => $image?->alt_text ?? $product->name,
                    'href' => $product->urlPath(),
                ];
            })
            ->values()
            ->all();
    }
}
