<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\Kes;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(): Response
    {
        $featured = Product::query()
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

                return [
                    'name' => $product->name,
                    'tag' => $product->category?->name ?? 'Vape Circuit',
                    'price' => Kes::format($product->min_price ?? 0),
                    'subtitle' => Str::limit($product->short_description ?: 'On the shelf now', 60),
                    'image' => $image?->payload()['jpeg'] ?? '/images/storefront/by-product1.jpg',
                    'imageAlt' => $image?->alt_text ?? $product->name,
                    'href' => $product->urlPath(),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('Home', [
            'brand' => [
                'name' => config('app.name', 'Vape Circuit'),
                'tagline' => 'Premium vapes, pods and e-liquids, delivered.',
            ],
            'featured' => $featured,
        ]);
    }
}
