<?php

namespace App\Services\Catalogue;

use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\ProductVariant;
use App\Support\Kes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class CatalogueQuery
{
    /**
     * @var list<string>
     */
    public const SORTS = ['relevance', 'newest', 'price_asc', 'price_desc', 'name'];

    /**
     * @var array<string, string>
     */
    public const SORT_LABELS = [
        'relevance' => 'Most relevant',
        'newest' => 'Newest',
        'price_asc' => 'Price: low to high',
        'price_desc' => 'Price: high to low',
        'name' => 'Name: A to Z',
    ];

    /**
     * @var list<string>
     */
    public const STOCK_FILTERS = ['in_stock', 'out_of_stock'];

    public const PER_PAGE = 12;

    /**
     * @return array<string, mixed>
     */
    public function run(Request $request, ?Category $category): array
    {
        $attributes = Attribute::query()->where('is_filterable', true)->orderBy('position')->orderBy('id')->get();
        $filters = $this->filters($request, $attributes);
        $products = $this->productsQuery($filters, $category, $attributes)
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (Product $product): array => $this->transformCard($product));

        return [
            'products' => $products,
            'filters' => $filters,
            'facets' => $this->facets($category, $attributes),
            'sort_options' => collect(self::SORT_LABELS)
                ->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])
                ->values()
                ->all(),
            'has_active_filters' => $this->hasActiveFilters($filters),
        ];
    }

    /**
     * @param  Collection<int, Attribute>  $attributes
     * @return array<string, mixed>
     */
    private function filters(Request $request, Collection $attributes): array
    {
        $q = trim((string) $request->query('q', ''));
        $q = mb_substr($q, 0, 120);

        $listParam = function (string $key, int $limit = 30) use ($request): array {
            $raw = $request->query($key);
            $raw = is_array($raw) ? $raw : ($raw !== null && $raw !== '' ? [$raw] : []);
            $values = [];

            foreach ($raw as $value) {
                if (! is_string($value) && ! is_numeric($value)) {
                    continue;
                }

                $value = trim((string) $value);

                if ($value !== '') {
                    $values[] = $value;
                }
            }

            return array_slice(array_values(array_unique($values)), 0, $limit);
        };

        $minPrice = $this->numericOrNull($request->query('min_price'));
        $maxPrice = $this->numericOrNull($request->query('max_price'));

        if ($minPrice !== null && $maxPrice !== null && $minPrice > $maxPrice) {
            [$minPrice, $maxPrice] = [$maxPrice, $minPrice];
        }

        $stock = $request->query('stock');
        $stock = is_string($stock) && in_array($stock, self::STOCK_FILTERS, true) ? $stock : null;

        $sort = $request->query('sort');
        $sort = is_string($sort) && in_array($sort, self::SORTS, true) ? $sort : ($q !== '' ? 'relevance' : 'newest');

        $rawAttrs = $request->query('attrs');
        $rawAttrs = is_array($rawAttrs) ? $rawAttrs : [];
        $attrs = [];

        foreach ($attributes as $attribute) {
            if (in_array($attribute->slug, ['brand', 'flavour'], true) || ! array_key_exists($attribute->slug, $rawAttrs)) {
                continue;
            }

            $value = $rawAttrs[$attribute->slug];

            if ($attribute->type === Attribute::TYPE_NUMBER) {
                $source = is_array($value) ? $value : [];
                $min = $this->numericOrNull($source['min'] ?? null);
                $max = $this->numericOrNull($source['max'] ?? null);

                if ($min !== null && $max !== null && $min > $max) {
                    [$min, $max] = [$max, $min];
                }

                if ($min !== null || $max !== null) {
                    $attrs[$attribute->slug] = array_filter(['min' => $min, 'max' => $max], fn ($item) => $item !== null);
                }

                continue;
            }

            $values = is_array($value) ? $value : [$value];
            $values = array_values(array_unique(array_filter(array_map(
                fn ($item) => is_scalar($item) ? trim((string) $item) : '',
                $values,
            ), fn (string $item) => $item !== '')));

            if ($attribute->type === Attribute::TYPE_BOOLEAN) {
                $bools = [];

                foreach ($values as $item) {
                    $normalized = strtolower($item);

                    if (in_array($normalized, ['1', 'true', 'yes'], true)) {
                        $bools[] = '1';
                    } elseif (in_array($normalized, ['0', 'false', 'no'], true)) {
                        $bools[] = '0';
                    }
                }

                if ($bools !== []) {
                    $attrs[$attribute->slug] = array_values(array_unique($bools));
                }

                continue;
            }

            if ($values !== []) {
                $attrs[$attribute->slug] = $values;
            }
        }

        return [
            'q' => $q,
            'category' => $listParam('category'),
            'brand' => $listParam('brand'),
            'flavour' => $listParam('flavour'),
            'min_price' => $minPrice,
            'max_price' => $maxPrice,
            'stock' => $stock,
            'attrs' => $attrs,
            'sort' => $sort,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  Collection<int, Attribute>  $attributes
     */
    private function productsQuery(array $filters, ?Category $category, Collection $attributes): Builder
    {
        $query = Product::query()->visible();
        $this->applyCategoryBase($query, $category);

        if ($filters['category'] !== []) {
            $ids = $this->categoryIdsForSlugs($filters['category']);

            if ($category !== null) {
                $ids = array_values(array_intersect($ids, $this->categoryIds($category)));
            }

            if ($ids === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('products.category_id', $ids);
            }
        }

        $bySlug = $attributes->keyBy('slug');

        foreach (['brand', 'flavour'] as $slug) {
            if ($filters[$slug] === [] || ! $bySlug->has($slug)) {
                continue;
            }

            $attribute = $bySlug->get($slug);
            $values = array_map('mb_strtolower', $filters[$slug]);

            $query->whereHas('attributeValues', function (Builder $valuesQuery) use ($attribute, $values): void {
                $valuesQuery->where('attribute_id', $attribute->id)
                    ->whereRaw('lower(value) in ('.implode(',', array_fill(0, count($values), '?')).')', $values);
            });
        }

        if ($filters['min_price'] !== null) {
            $query->whereRaw(
                '(select min(pv.price) from product_variants pv where pv.product_id = products.id and pv.is_active = true) >= ?',
                [$filters['min_price']],
            );
        }

        if ($filters['max_price'] !== null) {
            $query->whereRaw(
                '(select min(pv.price) from product_variants pv where pv.product_id = products.id and pv.is_active = true) <= ?',
                [$filters['max_price']],
            );
        }

        if ($filters['stock'] === 'in_stock') {
            $query->whereHas('activeVariants', fn (Builder $variants) => $variants->where('stock', '>', 0));
        } elseif ($filters['stock'] === 'out_of_stock') {
            $query->whereDoesntHave('activeVariants', fn (Builder $variants) => $variants->where('stock', '>', 0));
        }

        foreach ($filters['attrs'] as $slug => $value) {
            if (! $bySlug->has($slug)) {
                continue;
            }

            $attribute = $bySlug->get($slug);

            if ($attribute->type === Attribute::TYPE_NUMBER) {
                $query->whereHas('attributeValues', function (Builder $valuesQuery) use ($attribute, $value): void {
                    $valuesQuery->where('attribute_id', $attribute->id);

                    if (isset($value['min'])) {
                        $valuesQuery->where('numeric_value', '>=', $value['min']);
                    }

                    if (isset($value['max'])) {
                        $valuesQuery->where('numeric_value', '<=', $value['max']);
                    }
                });
            } elseif ($attribute->type === Attribute::TYPE_BOOLEAN) {
                $query->whereHas('attributeValues', function (Builder $valuesQuery) use ($attribute, $value): void {
                    $valuesQuery->where('attribute_id', $attribute->id)
                        ->whereIn('boolean_value', array_map(fn (string $item) => $item === '1', $value));
                });
            } else {
                $lower = array_map('mb_strtolower', $value);

                $query->whereHas('attributeValues', function (Builder $valuesQuery) use ($attribute, $lower): void {
                    $valuesQuery->where('attribute_id', $attribute->id)
                        ->whereRaw('lower(value) in ('.implode(',', array_fill(0, count($lower), '?')).')', $lower);
                });
            }
        }

        $tsQuery = $this->tsQuery($filters['q']);

        if ($tsQuery !== null) {
            $query->whereRaw("products.search_vector @@ to_tsquery('simple', ?)", [$tsQuery]);
        }

        $query->with([
            'category.parent:id,name,slug,parent_id',
            'images',
            'attributeValues.attribute',
            'activeVariants' => fn ($variants) => $variants
                ->orderBy('position')
                ->orderBy('id')
                ->select(['id', 'product_id', 'name', 'sku', 'price', 'stock', 'is_active', 'position']),
        ])
            ->withMin('activeVariants as min_price', 'price')
            ->withMax('activeVariants as max_price', 'price')
            ->withSum('activeVariants as total_stock', 'stock')
            ->withCount('activeVariants as active_variants_count');

        match ($filters['sort']) {
            'price_asc' => $query->orderByRaw(
                '(select min(pv.price) from product_variants pv where pv.product_id = products.id and pv.is_active = true) asc nulls last'
            )->orderBy('products.name')->orderBy('products.id'),
            'price_desc' => $query->orderByRaw(
                '(select min(pv.price) from product_variants pv where pv.product_id = products.id and pv.is_active = true) desc nulls last'
            )->orderBy('products.name')->orderBy('products.id'),
            'name' => $query->orderByRaw('lower(products.name) asc')->orderBy('products.id'),
            'relevance' => $tsQuery !== null
                ? $query->orderByRaw("ts_rank_cd(products.search_vector, to_tsquery('simple', ?)) desc", [$tsQuery])
                    ->orderByDesc('products.is_featured')
                    ->orderByDesc('products.created_at')
                    ->orderByDesc('products.id')
                : $query->orderByDesc('products.is_featured')
                    ->orderByDesc('products.created_at')
                    ->orderByDesc('products.id'),
            default => $query->orderByDesc('products.created_at')->orderByDesc('products.id'),
        };

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    private function transformCard(Product $product): array
    {
        $category = $product->category;
        $min = (float) ($product->min_price ?? 0);
        $max = (float) ($product->max_price ?? $min);
        $stock = (int) ($product->total_stock ?? 0);
        $primaryImage = $product->images->first();

        return [
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'url' => $product->urlPath(),
            'category' => $category ? [
                'name' => $category->name,
                'url' => $category->urlPath(),
            ] : null,
            'short_description' => $product->short_description,
            'price' => [
                'min' => $min,
                'max' => $max,
                'is_range' => $max > $min,
                'label' => $max > $min ? 'From '.Kes::format($min) : Kes::format($min),
            ],
            'stock_state' => $stock <= 0 ? 'out_of_stock' : ($stock <= 5 ? 'low_stock' : 'in_stock'),
            'in_stock' => $stock > 0,
            'total_stock' => $stock,
            'variant_count' => (int) ($product->active_variants_count ?? 0),
            'quick_add_variants' => $product->activeVariants->map(fn (ProductVariant $variant): array => [
                'id' => $variant->id,
                'name' => $variant->name,
                'sku' => $variant->sku,
                'price' => (float) $variant->price,
                'price_label' => Kes::format((float) $variant->price),
                'stock' => (int) $variant->stock,
                'in_stock' => $variant->stock > 0,
            ])->values()->all(),
            'is_featured' => (bool) $product->is_featured,
            'image' => $primaryImage?->payload(),
            'brand' => $product->attributeValue('brand'),
            'flavour' => $product->attributeValue('flavour'),
        ];
    }

    /**
     * @param  Collection<int, Attribute>  $attributes
     * @return array<string, mixed>
     */
    private function facets(?Category $category, Collection $attributes): array
    {
        $baseIds = Product::query()->visible();
        $this->applyCategoryBase($baseIds, $category);
        $baseIds->select('products.id');

        $priceRow = ProductVariant::query()
            ->where('product_variants.is_active', true)
            ->whereIn('product_variants.product_id', $baseIds)
            ->selectRaw('min(price) as min_value, max(price) as max_value')
            ->first();

        $categories = Category::query()
            ->active()
            ->where(function (Builder $query): void {
                $query->whereNull('parent_id')
                    ->orWhereHas('parent', fn (Builder $parent) => $parent->where('is_active', true));
            })
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'parent_id', 'name', 'slug', 'position']);

        $roots = $categories->whereNull('parent_id')->values()->map(function (Category $root) use ($categories): array {
            return [
                'id' => $root->id,
                'name' => $root->name,
                'slug' => $root->slug,
                'url' => $root->urlPath(),
                'children' => $categories->where('parent_id', $root->id)->values()->map(fn (Category $child): array => [
                    'id' => $child->id,
                    'name' => $child->name,
                    'slug' => $child->slug,
                    'url' => $child->urlPath(),
                ])->all(),
            ];
        })->all();

        $valueFacet = function (Attribute $attribute) use ($baseIds): array {
            return ProductAttributeValue::query()
                ->where('attribute_id', $attribute->id)
                ->whereIn('product_id', $baseIds)
                ->whereNotNull('value')
                ->where('value', '!=', '')
                ->selectRaw('min(value) as label')
                ->groupByRaw('lower(value)')
                ->orderByRaw('lower(min(value)) asc')
                ->pluck('label')
                ->all();
        };

        $bySlug = $attributes->keyBy('slug');
        $brands = $bySlug->has('brand') ? $valueFacet($bySlug->get('brand')) : [];
        $flavours = $bySlug->has('flavour') ? $valueFacet($bySlug->get('flavour')) : [];

        $typed = [];

        foreach ($attributes as $attribute) {
            if (in_array($attribute->slug, ['brand', 'flavour'], true)) {
                continue;
            }

            if ($attribute->type === Attribute::TYPE_NUMBER) {
                $bounds = ProductAttributeValue::query()
                    ->where('attribute_id', $attribute->id)
                    ->whereIn('product_id', $baseIds)
                    ->whereNotNull('numeric_value')
                    ->selectRaw('min(numeric_value) as min_value, max(numeric_value) as max_value')
                    ->first();

                if ($bounds?->min_value === null) {
                    continue;
                }

                $typed[] = [
                    'slug' => $attribute->slug,
                    'name' => $attribute->name,
                    'type' => Attribute::TYPE_NUMBER,
                    'unit' => $attribute->unit,
                    'min' => (float) $bounds->min_value,
                    'max' => (float) $bounds->max_value,
                ];

                continue;
            }

            if ($attribute->type === Attribute::TYPE_BOOLEAN) {
                $present = ProductAttributeValue::query()
                    ->where('attribute_id', $attribute->id)
                    ->whereIn('product_id', $baseIds)
                    ->whereNotNull('boolean_value')
                    ->selectRaw('distinct boolean_value')
                    ->pluck('boolean_value')
                    ->map(fn ($value) => (bool) $value)
                    ->unique()
                    ->values();

                if ($present->isEmpty()) {
                    continue;
                }

                $options = [];

                if ($present->contains(true)) {
                    $options[] = ['value' => '1', 'label' => 'Yes'];
                }

                if ($present->contains(false)) {
                    $options[] = ['value' => '0', 'label' => 'No'];
                }

                $typed[] = [
                    'slug' => $attribute->slug,
                    'name' => $attribute->name,
                    'type' => Attribute::TYPE_BOOLEAN,
                    'options' => $options,
                ];

                continue;
            }

            $options = $valueFacet($attribute);

            if ($options === []) {
                continue;
            }

            $typed[] = [
                'slug' => $attribute->slug,
                'name' => $attribute->name,
                'type' => Attribute::TYPE_TEXT,
                'options' => array_map(fn (string $option): array => ['value' => $option, 'label' => $option], $options),
            ];
        }

        return [
            'categories' => $roots,
            'brands' => $brands,
            'flavours' => $flavours,
            'attributes' => $typed,
            'price' => [
                'min' => (float) ($priceRow?->min_value ?? 0),
                'max' => (float) ($priceRow?->max_value ?? 0),
            ],
        ];
    }

    private function applyCategoryBase(Builder $query, ?Category $category): void
    {
        if ($category === null) {
            return;
        }

        $query->whereIn('products.category_id', $this->categoryIds($category));
    }

    /**
     * @return list<int>
     */
    private function categoryIds(Category $category): array
    {
        if ($category->parent_id === null) {
            $children = Category::query()
                ->where('parent_id', $category->id)
                ->where('is_active', true)
                ->pluck('id')
                ->all();

            return [(int) $category->id, ...array_map('intval', $children)];
        }

        return [(int) $category->id];
    }

    /**
     * @param  list<string>  $slugs
     * @return list<int>
     */
    private function categoryIdsForSlugs(array $slugs): array
    {
        $categories = Category::query()->whereIn('slug', $slugs)->active()->get();
        $ids = [];

        foreach ($categories as $category) {
            $ids = [...$ids, ...$this->categoryIds($category)];
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function hasActiveFilters(array $filters): bool
    {
        return $filters['q'] !== ''
            || $filters['category'] !== []
            || $filters['brand'] !== []
            || $filters['flavour'] !== []
            || $filters['min_price'] !== null
            || $filters['max_price'] !== null
            || $filters['stock'] !== null
            || $filters['attrs'] !== [];
    }

    private function numericOrNull(mixed $value): ?float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        $number = (float) $value;

        return $number >= 0 ? $number : null;
    }

    private function tsQuery(string $q): ?string
    {
        if ($q === '') {
            return null;
        }

        preg_match_all('/[a-z0-9]+/', strtolower($q), $matches);
        $tokens = array_slice(array_values(array_unique($matches[0] ?? [])), 0, 8);

        if ($tokens === []) {
            return null;
        }

        return implode(' & ', array_map(fn (string $token): string => $token.':*', $tokens));
    }
}
