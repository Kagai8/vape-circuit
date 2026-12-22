<?php

namespace App\Http\Controllers;

use App\Models\Attribute;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Redirect;
use App\Services\Catalogue\CatalogueSeo;
use App\Support\Kes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function show(Request $request, string $slug): Response|RedirectResponse
    {
        $product = Product::query()->visible()->where('slug', $slug)->first();

        if ($product === null) {
            $redirect = Redirect::query()->where('old_path', "/products/{$slug}")->first();

            if ($redirect !== null) {
                return redirect()->to($redirect->new_path, $redirect->status_code ?: 301);
            }

            abort(404);
        }

        $product->load([
            'category.parent',
            'images',
            'attributeValues.attribute',
            'optionGroups.values',
            'variants.optionValues',
        ]);

        $safeCategory = $product->category;

        if ($safeCategory === null) {
            abort(404);
        }

        $activeVariants = $product->variants->where('is_active', true)->values();
        $defaultVariant = $activeVariants->first(fn (ProductVariant $variant): bool => $variant->stock > 0)
            ?? $activeVariants->first();
        $prices = $activeVariants->map(fn (ProductVariant $variant): float => (float) $variant->price);
        $minPrice = $prices->min() ?? 0.0;
        $maxPrice = $prices->max() ?? $minPrice;

        $breadcrumbs = [
            ['label' => 'Home', 'url' => '/'],
            ['label' => 'Shop', 'url' => '/shop'],
        ];

        if ($safeCategory->parent !== null) {
            $breadcrumbs[] = ['label' => $safeCategory->parent->name, 'url' => $safeCategory->parent->urlPath()];
        }

        $breadcrumbs[] = ['label' => $safeCategory->name, 'url' => $safeCategory->urlPath()];
        $breadcrumbs[] = ['label' => $product->name, 'url' => $product->urlPath()];

        $attributes = $product->attributeValues
            ->filter(fn ($value): bool => $value->attribute !== null)
            ->map(function ($value): ?array {
                $attribute = $value->attribute;

                $formatted = match ($attribute->type) {
                    Attribute::TYPE_BOOLEAN => $value->boolean_value ? 'Yes' : 'No',
                    Attribute::TYPE_NUMBER => $value->numeric_value !== null
                        ? rtrim(rtrim((string) $value->numeric_value, '0'), '.')
                        : null,
                    default => $value->value,
                };

                if ($formatted === null || $formatted === '') {
                    return null;
                }

                return [
                    'name' => $attribute->unit ? "{$attribute->name} ({$attribute->unit})" : $attribute->name,
                    'slug' => $attribute->slug,
                    'type' => $attribute->type,
                    'value' => $formatted,
                ];
            })
            ->filter()
            ->values()
            ->all();

        $payload = [
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'url' => $product->urlPath(),
            'short_description' => $product->short_description,
            'description' => $product->description,
            'is_featured' => (bool) $product->is_featured,
            'category' => [
                'id' => $safeCategory->id,
                'name' => $safeCategory->name,
                'url' => $safeCategory->urlPath(),
                'parent' => $safeCategory->parent ? [
                    'name' => $safeCategory->parent->name,
                    'url' => $safeCategory->parent->urlPath(),
                ] : null,
            ],
            'breadcrumbs' => $breadcrumbs,
            'images' => $product->images->map(fn ($image): array => $image->payload())->values()->all(),
            'attributes' => $attributes,
            'option_groups' => $product->optionGroups->map(fn ($group): array => [
                'id' => $group->id,
                'name' => $group->name,
                'values' => $group->values->map(fn ($value): array => [
                    'id' => $value->id,
                    'value' => $value->value,
                ])->values()->all(),
            ])->filter(fn (array $group): bool => $group['values'] !== [])->values()->all(),
            'variants' => $activeVariants->map(fn (ProductVariant $variant): array => [
                'id' => $variant->id,
                'name' => $variant->name,
                'sku' => $variant->sku,
                'price' => (float) $variant->price,
                'price_label' => Kes::format($variant->price),
                'compare_at_price' => $variant->compare_at_price !== null ? (float) $variant->compare_at_price : null,
                'compare_at_label' => $variant->compare_at_price !== null ? Kes::format($variant->compare_at_price) : null,
                'stock' => (int) $variant->stock,
                'is_active' => (bool) $variant->is_active,
                'in_stock' => $variant->stock > 0,
                'options' => $variant->optionValues
                    ->mapWithKeys(fn ($value): array => [(string) $value->product_option_group_id => $value->id])
                    ->all(),
            ])->values()->all(),
            'default_variant_id' => $defaultVariant?->id,
            'price_range' => [
                'min' => $minPrice,
                'max' => $maxPrice,
                'is_range' => $maxPrice > $minPrice,
                'label' => $maxPrice > $minPrice ? 'From '.Kes::format($minPrice) : Kes::format($minPrice),
            ],
            'in_stock' => $activeVariants->contains(fn (ProductVariant $variant): bool => $variant->stock > 0),
            'image' => $product->images->first()?->payload(),
        ];

        return Inertia::render('Product', [
            'product' => $payload,
            'seo' => CatalogueSeo::product($product, $breadcrumbs),
        ]);
    }
}
