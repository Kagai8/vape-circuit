<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductSaveRequest;
use App\Services\Audit\AuditLogger;
use App\Services\Catalogue\ImagePipeline;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Support\Kes;
use App\Support\TablePagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $status = $request->query('status');
        $status = is_string($status) && in_array($status, Product::STATUSES, true) ? $status : null;
        $categoryId = $request->query('category');
        $categoryId = is_numeric($categoryId) ? (int) $categoryId : null;
        $stock = $request->query('stock');
        $stock = is_string($stock) && in_array($stock, ['low', 'out'], true) ? $stock : null;

        $query = Product::query()
            ->with(['category.parent', 'images', 'variants' => fn ($variants) => $variants->orderBy('id')])
            ->withCount('variants')
            ->withExists('orderItems as has_orders')
            ->withMin('variants as min_price', 'price')
            ->withMax('variants as max_price', 'price')
            ->withSum('variants as total_stock', 'stock')
            ->withExists(['variants as has_low_stock' => fn ($variants) => $variants->where('is_active', true)->where('stock', '>', 0)->whereColumn('stock', '<=', 'low_stock_threshold')])
            ->withExists(['variants as has_out_of_stock' => fn ($variants) => $variants->where('is_active', true)->where('stock', '<=', 0)])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($q !== '') {
            $query->where(function ($search) use ($q): void {
                $search->where('name', 'ilike', "%{$q}%")
                    ->orWhere('slug', 'ilike', "%{$q}%")
                    ->orWhereHas('variants', fn ($variants) => $variants->where('sku', 'ilike', "%{$q}%"));
            });
        }

        if ($status !== null) {
            $query->where('status', $status);
        }

        if ($stock === 'low') {
            $query->whereHas('variants', fn ($variants) => $variants->where('is_active', true)->where('stock', '>', 0)->whereColumn('stock', '<=', 'low_stock_threshold'));
        } elseif ($stock === 'out') {
            $query->whereHas('variants', fn ($variants) => $variants->where('is_active', true)->where('stock', '<=', 0));
        }

        if ($categoryId !== null) {
            $category = Category::query()->find($categoryId);

            if ($category !== null) {
                $ids = [$category->id];
                if ($category->parent_id === null) {
                    $ids = [
                        ...$ids,
                        ...Category::query()->where('parent_id', $category->id)->pluck('id')->all(),
                    ];
                }
                $query->whereIn('category_id', $ids);
            }
        }

        $products = $query->paginate(TablePagination::resolve($request))->withQueryString()->through(function (Product $product): array {
            $min = (float) ($product->min_price ?? 0);
            $max = (float) ($product->max_price ?? $min);
            $category = $product->category;
            $parentName = $category?->parent?->name;

            return [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'url' => $product->urlPath(),
                'preview_url' => route('admin.products.preview', $product),
                'short_description' => $product->short_description,
                'description' => $product->description,
                'status' => $product->status,
                'is_featured' => (bool) $product->is_featured,
                'category' => $category ? [
                    'id' => $category->id,
                    'name' => $parentName ? "{$parentName} / {$category->name}" : $category->name,
                ] : null,
                'price_label' => $max > $min ? Kes::format($min).' – '.Kes::format($max) : Kes::format($min),
                'variants_count' => (int) $product->variants_count,
                'variants' => $product->variants->map(fn (ProductVariant $variant): array => [
                    'id' => $variant->id,
                    'name' => $variant->name,
                    'sku' => $variant->sku,
                    'price_label' => Kes::format($variant->price),
                    'stock' => (int) $variant->stock,
                    'is_active' => (bool) $variant->is_active,
                ])->values()->all(),
                'has_orders' => (bool) $product->has_orders,
                'total_stock' => (int) ($product->total_stock ?? 0),
                'has_low_stock' => (bool) $product->has_low_stock,
                'has_out_of_stock' => (bool) $product->has_out_of_stock,
                'image' => $product->images->first()?->payload(),
                'updated_at' => $product->updated_at?->toDateString(),
            ];
        });

        return Inertia::render('admin/products/index', [
            'products' => $products,
            'filters' => [
                'q' => $q,
                'status' => $status,
                'category' => $categoryId,
                'stock' => $stock,
            ],
            'categories' => $this->flatCategories(),
            'statuses' => Product::STATUSES,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/products/form', [
            'product' => null,
            'category_tree' => $this->categoryTree(),
            'attributes' => $this->attributeList(),
            'stock_movements' => [],
        ]);
    }

    public function store(ProductSaveRequest $request, AuditLogger $audit): RedirectResponse
    {
        $product = $this->persist(new Product, $request);
        $audit->record($request, 'product.created', "Created product “{$product->name}”", $product, $this->auditSnapshot($product, $request));

        return redirect()
            ->route('admin.products.index')
            ->with('success', "Product “{$product->name}” created. It’s at the top of the list.");
    }

    public function edit(Product $product): Response
    {
        $product->load([
            'category.parent',
            'images',
            'attributeValues.attribute',
            'optionGroups.values',
            'variants.optionValues',
        ]);

        $groups = $product->optionGroups->values();
        $attributes = [];

        foreach ($product->attributeValues as $value) {
            $attribute = $value->attribute;

            if ($attribute === null) {
                continue;
            }

            $attributes[$attribute->slug] = match ($attribute->type) {
                Attribute::TYPE_BOOLEAN => $value->boolean_value === null ? '' : ($value->boolean_value ? '1' : '0'),
                Attribute::TYPE_NUMBER => $value->numeric_value === null
                    ? ''
                    : rtrim(rtrim((string) $value->numeric_value, '0'), '.'),
                default => $value->value ?? '',
            };
        }

        $payload = [
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'short_description' => $product->short_description,
            'description' => $product->description,
            'status' => $product->status,
            'is_featured' => (bool) $product->is_featured,
            'meta_title' => $product->meta_title,
            'meta_description' => $product->meta_description,
            'category_id' => $product->category_id,
            'url' => $product->urlPath(),
            'attributes' => $attributes,
            'option_groups' => $groups->map(fn ($group): array => [
                'name' => $group->name,
                'values' => $group->values->pluck('value')->values()->all(),
            ])->all(),
            'variants' => $product->variants->values()->map(function (ProductVariant $variant) use ($groups): array {
                $options = [];

                foreach ($groups as $index => $group) {
                    $selected = $variant->optionValues->firstWhere('product_option_group_id', $group->id);
                    $options[$index] = $selected?->value ?? '';
                }

                return [
                    'id' => $variant->id,
                    'name' => $variant->name,
                    'sku' => $variant->sku,
                    'price' => (float) $variant->price,
                    'compare_at_price' => $variant->compare_at_price !== null ? (float) $variant->compare_at_price : null,
                    'stock' => (int) $variant->stock,
                    'low_stock_threshold' => (int) ($variant->low_stock_threshold ?? 5),
                    'is_active' => (bool) $variant->is_active,
                    'options' => $options,
                ];
            })->all(),
            'images' => $product->images->map(fn ($image): array => $image->payload())->values()->all(),
        ];

        $movements = StockMovement::query()
            ->whereHas('variant', fn ($query) => $query->where('product_id', $product->id))
            ->with(['variant:id,sku', 'user:id,name'])
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(fn (StockMovement $movement): array => [
                'id' => $movement->id,
                'sku' => $movement->variant?->sku,
                'quantity' => $movement->quantity,
                'stock_after' => $movement->stock_after,
                'reason' => $movement->reason,
                'note' => $movement->note,
                'user' => $movement->user?->name,
                'created_at' => $movement->created_at?->toDateTimeString(),
            ])
            ->all();

        return Inertia::render('admin/products/form', [
            'product' => $payload,
            'category_tree' => $this->categoryTree(),
            'attributes' => $this->attributeList(),
            'stock_movements' => $movements,
        ]);
    }

    public function update(ProductSaveRequest $request, Product $product, AuditLogger $audit): RedirectResponse
    {
        $this->persist($product, $request);
        $product->refresh();
        $audit->record($request, 'product.updated', "Updated product “{$product->name}”", $product, $this->auditSnapshot($product, $request));

        return redirect()
            ->route('admin.products.index')
            ->with('success', "Product “{$product->name}” saved.");
    }

    public function destroy(
        Request $request,
        Product $product,
        AuditLogger $audit,
        ImagePipeline $images,
    ): RedirectResponse {
        if ($product->variants()->where('stock', '>', 0)->exists()) {
            throw ValidationException::withMessages([
                'product' => 'This product still has stock. Set every variant’s stock to 0 before deleting it, or switch it to Draft to hide it from the shop.',
            ]);
        }

        if ($product->orderItems()->exists()) {
            throw ValidationException::withMessages([
                'product' => 'This product is linked to existing orders, so it can’t be deleted. Switch it to Draft instead to hide it from the shop.',
            ]);
        }

        $name = $product->name;
        $slug = $product->slug;
        $productId = $product->id;
        $variantCount = $product->variants()->count();
        $imageFiles = $product->images()->get(['path', 'original_path'])
            ->map(fn ($image): array => [$image->path, $image->original_path])
            ->all();

        DB::transaction(fn () => $product->delete());

        foreach ($imageFiles as [$path, $originalPath]) {
            $images->delete($path, $originalPath);
        }

        $audit->record($request, 'product.deleted', "Deleted product “{$name}”", null, [
            'product_id' => $productId,
            'slug' => $slug,
            'variants' => $variantCount,
        ]);

        return redirect()
            ->route('admin.products.index')
            ->with('success', "Product “{$name}” deleted.");
    }

    private function persist(Product $product, ProductSaveRequest $request): Product
    {
        return DB::transaction(function () use ($product, $request): Product {
            $input = $request->validated();
            $category = Category::query()->findOrFail($input['category_id']);
            $isNew = ! $product->exists;
            $slug = $this->uniqueSlug((string) ($input['slug'] ?? ''), $input['name'], $isNew ? null : $product->id);

            $product->fill([
                'category_id' => $category->id,
                'name' => trim($input['name']),
                'slug' => $slug,
                'short_description' => $this->nullableTrim($input['short_description'] ?? null),
                'description' => $this->nullableTrim($input['description'] ?? null),
                'status' => $input['status'],
                'is_featured' => (bool) ($input['is_featured'] ?? false),
                'meta_title' => $this->nullableTrim($input['meta_title'] ?? null),
                'meta_description' => $this->nullableTrim($input['meta_description'] ?? null),
            ]);
            $product->save();

            $this->syncAttributes($product, $request->input('attributes', []));
            $this->syncVariants(
                $product,
                $request->input('option_groups', []),
                $request->input('variants', []),
                $request->user()?->id,
                $this->nullableTrim($input['stock_note'] ?? null),
            );

            return $product;
        });
    }

    private function syncAttributes(Product $product, mixed $rawAttributes): void
    {
        ProductAttributeValue::query()->where('product_id', $product->id)->delete();

        if (! is_array($rawAttributes)) {
            return;
        }

        foreach (Attribute::query()->orderBy('id')->get() as $attribute) {
            if (! array_key_exists($attribute->slug, $rawAttributes)) {
                continue;
            }

            $raw = $rawAttributes[$attribute->slug];

            if ($raw === null || (is_string($raw) && trim($raw) === '')) {
                continue;
            }

            if ($attribute->type === Attribute::TYPE_BOOLEAN) {
                ProductAttributeValue::create([
                    'product_id' => $product->id,
                    'attribute_id' => $attribute->id,
                    'boolean_value' => filter_var($raw, FILTER_VALIDATE_BOOLEAN),
                ]);
            } elseif ($attribute->type === Attribute::TYPE_NUMBER) {
                ProductAttributeValue::create([
                    'product_id' => $product->id,
                    'attribute_id' => $attribute->id,
                    'numeric_value' => (float) $raw,
                ]);
            } else {
                ProductAttributeValue::create([
                    'product_id' => $product->id,
                    'attribute_id' => $attribute->id,
                    'value' => trim((string) $raw),
                ]);
            }
        }
    }

    private function syncVariants(
        Product $product,
        mixed $groupsInput,
        mixed $variantsInput,
        ?int $userId,
        ?string $stockNote,
    ): void {
        $groupsInput = is_array($groupsInput) ? array_values($groupsInput) : [];
        $variantsInput = is_array($variantsInput) ? array_values($variantsInput) : [];

        $existingVariants = $product->variants()->get()->keyBy('id');

        $product->optionGroups()->delete();

        $groupModels = [];
        $groupValues = [];

        foreach ($groupsInput as $groupIndex => $groupData) {
            $group = $product->optionGroups()->create([
                'name' => trim((string) ($groupData['name'] ?? '')),
                'position' => $groupIndex,
            ]);
            $groupModels[$groupIndex] = $group;
            $map = [];

            foreach (array_values($groupData['values'] ?? []) as $valueIndex => $rawValue) {
                $valueText = trim((string) $rawValue);

                if ($valueText === '') {
                    continue;
                }

                $value = $group->values()->create([
                    'value' => $valueText,
                    'position' => $valueIndex,
                ]);
                $map[mb_strtolower($valueText)] = $value;
            }

            $groupValues[$groupIndex] = $map;
        }

        $groupCount = count($groupModels);
        $keepIds = [];
        $position = 0;

        foreach ($variantsInput as $variantData) {
            if (! is_array($variantData)) {
                continue;
            }

            $variantId = $variantData['id'] ?? null;
            $variant = null;

            if ($variantId !== null && $variantId !== '') {
                $variant = $existingVariants->get((int) $variantId);

                if ($variant === null) {
                    throw ValidationException::withMessages(['variants' => 'One of the variants could not be found.']);
                }

                $existingVariants->forget($variant->id);
            } else {
                $variant = new ProductVariant(['product_id' => $product->id]);
            }

            $oldStock = $variant->exists ? (int) $variant->stock : null;
            $selectedPairs = [];
            $signatureParts = [];

            if ($groupCount > 0) {
                $options = is_array($variantData['options'] ?? null) ? $variantData['options'] : [];

                foreach ($groupModels as $groupIndex => $group) {
                    $raw = trim((string) ($options[$groupIndex] ?? $options[(string) $groupIndex] ?? ''));
                    $value = $groupValues[$groupIndex][mb_strtolower($raw)] ?? null;

                    if ($value === null) {
                        throw ValidationException::withMessages(['variants' => 'A selected option value is invalid.']);
                    }

                    $selectedPairs[] = [$group, $value];
                    $signatureParts[] = $group->id.':'.$value->id;
                }
            }

            $variant->fill([
                'name' => $this->nullableTrim($variantData['name'] ?? null),
                'sku' => trim((string) $variantData['sku']),
                'price' => round((float) $variantData['price'], 2),
                'compare_at_price' => isset($variantData['compare_at_price']) && $variantData['compare_at_price'] !== null && $variantData['compare_at_price'] !== ''
                    ? round((float) $variantData['compare_at_price'], 2)
                    : null,
                'stock' => (int) $variantData['stock'],
                'low_stock_threshold' => isset($variantData['low_stock_threshold']) && $variantData['low_stock_threshold'] !== '' && $variantData['low_stock_threshold'] !== null
                    ? max(0, (int) $variantData['low_stock_threshold'])
                    : 5,
                'is_active' => (bool) ($variantData['is_active'] ?? true),
                'option_signature' => $groupCount > 0 ? implode('|', $signatureParts) : '',
                'position' => $position,
            ]);
            $variant->product_id = $product->id;
            $variant->save();

            $keepIds[] = $variant->id;
            $position++;

            DB::table('product_variant_options')->where('product_variant_id', $variant->id)->delete();

            foreach ($selectedPairs as [$group, $value]) {
                DB::table('product_variant_options')->insert([
                    'product_variant_id' => $variant->id,
                    'product_option_group_id' => $group->id,
                    'product_option_value_id' => $value->id,
                ]);
            }

            $newStock = (int) $variant->stock;

            if ($oldStock === null) {
                if ($newStock > 0) {
                    StockMovement::record($variant, $newStock, 'initial', $userId, $stockNote ?: 'Initial stock');
                }
            } elseif ($newStock !== $oldStock) {
                StockMovement::record(
                    $variant,
                    $newStock - $oldStock,
                    'manual',
                    $userId,
                    $stockNote ?: 'Stock updated in product editor',
                );
            }
        }

        foreach ($existingVariants as $variant) {
            $variant->delete();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function auditSnapshot(Product $product, ProductSaveRequest $request): array
    {
        $variants = $product->variants()->get()
            ->map(fn (ProductVariant $variant): array => [
                'sku' => $variant->sku,
                'price' => (float) $variant->price,
                'stock' => (int) $variant->stock,
                'low_stock_threshold' => (int) $variant->low_stock_threshold,
                'is_active' => (bool) $variant->is_active,
            ])
            ->values()
            ->all();

        return [
            'status' => $product->status,
            'category_id' => $product->category_id,
            'is_featured' => (bool) $product->is_featured,
            'stock_note' => $request->input('stock_note'),
            'variants' => $variants,
        ];
    }

    private function uniqueSlug(string $slugInput, string $name, ?int $ignoreId): string
    {
        $base = trim($slugInput) !== '' ? trim($slugInput) : Str::slug($name);
        $base = Str::limit($base !== '' ? $base : 'product', 170, '');
        $slug = $base;
        $counter = 2;

        while (Product::query()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = Str::limit($base, 170 - strlen((string) $counter) - 1, '').'-'.$counter;
            $counter++;
        }

        return $slug;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function flatCategories(): array
    {
        $all = Category::query()->orderBy('position')->orderBy('id')->get(['id', 'parent_id', 'name', 'is_active']);
        $roots = $all->whereNull('parent_id')->values();
        $result = [];

        foreach ($roots as $root) {
            $result[] = ['id' => $root->id, 'label' => $root->name, 'is_active' => $root->is_active];

            foreach ($all->where('parent_id', $root->id) as $child) {
                $result[] = ['id' => $child->id, 'label' => "{$root->name} / {$child->name}", 'is_active' => $child->is_active];
            }
        }

        return $result;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function categoryTree(): array
    {
        $all = Category::query()->orderBy('position')->orderBy('id')->get(['id', 'parent_id', 'name', 'slug', 'is_active']);

        return $all->whereNull('parent_id')->values()->map(fn (Category $root): array => [
            'id' => $root->id,
            'name' => $root->name,
            'slug' => $root->slug,
            'is_active' => (bool) $root->is_active,
            'children' => $all->where('parent_id', $root->id)->values()->map(fn (Category $child): array => [
                'id' => $child->id,
                'name' => $child->name,
                'slug' => $child->slug,
                'is_active' => (bool) $child->is_active,
            ])->all(),
        ])->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function attributeList(): array
    {
        return Attribute::query()->orderBy('position')->orderBy('id')->get()->map(fn (Attribute $attribute): array => [
            'id' => $attribute->id,
            'name' => $attribute->name,
            'slug' => $attribute->slug,
            'type' => $attribute->type,
            'unit' => $attribute->unit,
            'is_filterable' => (bool) $attribute->is_filterable,
        ])->all();
    }
}
