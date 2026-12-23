<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class SitemapController extends Controller
{
    public function page(): InertiaResponse
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->with('parent:id,name,slug')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'parent_id']);

        $products = Product::query()
            ->visible()
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'category_id'])
            ->map(fn (Product $product): array => [
                'name' => $product->name,
                'url' => $product->urlPath(),
            ])
            ->values()
            ->all();

        return Inertia::render('Sitemap', [
            'categories' => $categories->map(fn (Category $category): array => [
                'name' => $category->name,
                'url' => $category->urlPath(),
                'parent' => $category->parent?->name,
            ])->values()->all(),
            'products' => $products,
            'pages' => Page::query()
                ->published()
                ->orderBy('title')
                ->get(['title', 'slug'])
                ->map(fn (Page $page): array => [
                    'name' => $page->title,
                    'url' => $page->urlPath(),
                ])
                ->values()
                ->all(),
        ]);
    }

    public function __invoke(): Response
    {
        $urls = [
            ['loc' => rtrim(url('/'), '/').'/', 'lastmod' => null],
            ['loc' => url('/shop'), 'lastmod' => null],
            ['loc' => url('/contact'), 'lastmod' => null],
        ];

        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'parent_id', 'updated_at']);

        $categorySlugs = $categories->keyBy('id');

        foreach ($categories as $category) {
            $parent = $category->parent_id !== null ? $categorySlugs->get($category->parent_id) : null;

            if ($category->parent_id !== null && $parent === null) {
                continue;
            }

            $urls[] = [
                'loc' => url($category->urlPath()),
                'lastmod' => $category->updated_at?->toAtomString(),
            ];
        }

        foreach (Product::query()->visible()->orderBy('name')->get(['slug', 'updated_at']) as $product) {
            $urls[] = [
                'loc' => url($product->urlPath()),
                'lastmod' => $product->updated_at?->toAtomString(),
            ];
        }

        foreach (Page::query()->published()->orderBy('title')->get(['slug', 'updated_at']) as $page) {
            $urls[] = [
                'loc' => url($page->urlPath()),
                'lastmod' => $page->updated_at?->toAtomString(),
            ];
        }

        return response()
            ->view('sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
