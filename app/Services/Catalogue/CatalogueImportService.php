<?php

namespace App\Services\Catalogue;

use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\ProductImage;
use App\Models\ProductImport;
use App\Models\ProductImportError;
use App\Models\ProductOptionGroup;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class CatalogueImportService
{
    public function __construct(
        private readonly ProductCsvParser $parser,
        private readonly ImagePipeline $images,
        private readonly RemoteImageDownloader $downloader,
    ) {}

    public function preview(UploadedFile $file, string $mode, ?int $userId): ProductImport
    {
        $mode = in_array($mode, [ProductImport::MODE_CREATE_ONLY, ProductImport::MODE_UPSERT], true)
            ? $mode
            : ProductImport::MODE_CREATE_ONLY;

        $contents = @file_get_contents($file->getRealPath());

        if ($contents === false || $contents === '') {
            throw ValidationException::withMessages(['file' => 'The CSV file could not be read.']);
        }

        $diskPath = 'imports/'.Str::ulid().'.csv';
        Storage::disk('local')->put($diskPath, $contents);

        $parsed = $this->parser->parse($contents);
        $this->validateDatabaseRules($parsed, $mode);
        $errors = $parsed['errors'];
        $hasErrors = collect($errors)->contains(fn (array $error): bool => ($error['severity'] ?? 'error') === 'error');

        $import = ProductImport::create([
            'user_id' => $userId,
            'filename' => basename($file->getClientOriginalName()),
            'disk_path' => $diskPath,
            'mode' => $mode,
            'status' => $hasErrors ? ProductImport::STATUS_INVALID : ProductImport::STATUS_PREVIEWED,
            'total_rows' => $parsed['total_rows'],
            'product_count' => count($parsed['groups']),
            'errors_count' => count($errors),
        ]);

        if ($errors !== []) {
            $import->errors()->createMany($errors);
        }

        return $import;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function previewGroups(ProductImport $import, int $limit = 8): array
    {
        $contents = $this->storedContents($import);

        if ($contents === null) {
            return [];
        }

        $parsed = $this->parser->parse($contents);

        return array_map(fn (array $group): array => [
            'name' => $group['product_name'],
            'slug' => $group['slug'],
            'category' => $group['category'].($group['subcategory'] ? ' / '.$group['subcategory'] : ''),
            'status' => $group['status'],
            'featured' => (bool) $group['featured'],
            'variants' => count($group['variants']),
            'option_groups' => array_map(fn (array $optionGroup): string => $optionGroup['name'], $group['option_groups']),
            'image_count' => count($group['image_urls']),
        ], array_slice($parsed['groups'], 0, $limit));
    }

    public function run(ProductImport $import): void
    {
        $import->refresh();

        if (! in_array($import->status, [ProductImport::STATUS_PREVIEWED, ProductImport::STATUS_QUEUED, ProductImport::STATUS_PROCESSING], true)) {
            return;
        }

        $contents = $this->storedContents($import);

        if ($contents === null) {
            $this->recordError($import, null, null, 'The uploaded CSV file could not be found.');
            $import->update([
                'status' => ProductImport::STATUS_FAILED,
                'failed_count' => $import->product_count,
                'errors_count' => $import->errors()->count(),
                'finished_at' => now(),
            ]);

            return;
        }

        $parsed = $this->parser->parse($contents);
        $blockingErrors = array_values(array_filter(
            $parsed['errors'],
            fn (array $error): bool => ($error['severity'] ?? 'error') === 'error',
        ));

        if ($blockingErrors !== []) {
            $import->errors()->createMany($blockingErrors);
            $import->update([
                'status' => ProductImport::STATUS_INVALID,
                'errors_count' => $import->errors()->count(),
                'finished_at' => now(),
            ]);

            return;
        }

        $import->update([
            'status' => ProductImport::STATUS_PROCESSING,
            'started_at' => now(),
            'finished_at' => null,
            'created_count' => 0,
            'updated_count' => 0,
            'failed_count' => 0,
            'errors_count' => 0,
        ]);

        $created = 0;
        $updated = 0;
        $failed = 0;
        $chunkSize = max(1, (int) config('catalogue.import_chunk_size', 25));

        foreach (array_chunk($parsed['groups'], $chunkSize) as $chunk) {
            foreach ($chunk as $group) {
                try {
                    $outcome = $this->importGroup($group, $import);
                    $outcome === 'created' ? $created++ : $updated++;
                } catch (Throwable $exception) {
                    $failed++;
                    $this->recordError($import, $group['first_row'] ?? null, null, $this->safeMessage($exception));
                }
            }

            $import->update([
                'created_count' => $created,
                'updated_count' => $updated,
                'failed_count' => $failed,
                'errors_count' => $import->errors()->count(),
            ]);
        }

        $errorsCount = $import->errors()->count();
        $status = ProductImport::STATUS_COMPLETED;

        if ($failed > 0 && ($created + $updated) === 0) {
            $status = ProductImport::STATUS_FAILED;
        } elseif ($failed > 0 || $errorsCount > 0) {
            $status = ProductImport::STATUS_COMPLETED_WITH_ERRORS;
        }

        $import->update([
            'status' => $status,
            'created_count' => $created,
            'updated_count' => $updated,
            'failed_count' => $failed,
            'errors_count' => $errorsCount,
            'finished_at' => now(),
        ]);
    }

    /**
     * @param  array{
     *     errors: list<array{row_number: ?int, column_name: ?string, message: string, severity: string}>,
     *     total_rows: int,
     *     groups: list<array<string, mixed>>
     * }  $parsed
     */
    private function validateDatabaseRules(array &$parsed, string $mode): void
    {
        $groups = $parsed['groups'];
        $slugs = array_values(array_filter(array_map(fn (array $group): string => (string) ($group['slug'] ?? ''), $groups)));
        $existingProducts = Product::query()->whereIn('slug', $slugs)->get()->keyBy('slug');
        $seenSkus = [];

        foreach ($groups as $groupIndex => $group) {
            $slug = (string) $group['slug'];
            $firstRow = (int) $group['first_row'];
            $existingProduct = $existingProducts->get($slug);

            if ($existingProduct !== null && $mode === ProductImport::MODE_CREATE_ONLY) {
                $parsed['errors'][] = $this->errorRow($firstRow, 'product_slug', 'A product with this slug already exists. Use upsert mode to update it.');
            }

            foreach ($group['variants'] as $variant) {
                $lowerSku = mb_strtolower($variant['sku']);
                $rowNumber = (int) $variant['row_number'];

                if (isset($seenSkus[$lowerSku]) && $seenSkus[$lowerSku] !== $slug) {
                    $parsed['errors'][] = $this->errorRow($rowNumber, 'variant_sku', "SKU {$variant['sku']} appears more than once in this file.");
                }

                $seenSkus[$lowerSku] = $slug;
                $dbVariant = ProductVariant::query()
                    ->whereRaw('lower(sku) = ?', [$lowerSku])
                    ->with('product:id,slug')
                    ->first();

                if ($dbVariant === null) {
                    continue;
                }

                if ($mode === ProductImport::MODE_CREATE_ONLY) {
                    $parsed['errors'][] = $this->errorRow($rowNumber, 'variant_sku', "SKU {$variant['sku']} already exists in the catalogue.");
                } elseif ($existingProduct === null || $dbVariant->product_id !== $existingProduct->id) {
                    $parsed['errors'][] = $this->errorRow($rowNumber, 'variant_sku', "SKU {$variant['sku']} is already used by another product.");
                }
            }

            $parsed['groups'][$groupIndex] = $group;
        }
    }

    /**
     * @param  array<string, mixed>  $group
     */
    private function importGroup(array $group, ProductImport $import): string
    {
        [$product, $outcome] = DB::transaction(fn (): array => $this->persistProduct($group, $import));

        $this->importImages($product, $group, $import);

        return $outcome;
    }

    /**
     * @param  array<string, mixed>  $group
     * @return array{0: Product, 1: string}
     */
    private function persistProduct(array $group, ProductImport $import): array
    {
        $slug = (string) $group['slug'];
        $existing = Product::query()->where('slug', $slug)->first();
        $isNew = $existing === null;

        if (! $isNew && $import->mode === ProductImport::MODE_CREATE_ONLY) {
            throw new RuntimeException('A product with this slug already exists.');
        }

        $parentCategory = $this->resolveCategory((string) $group['category'], null);
        $category = $group['subcategory'] !== null && trim((string) $group['subcategory']) !== ''
            ? $this->resolveCategory((string) $group['subcategory'], $parentCategory)
            : $parentCategory;

        $product = $existing ?? new Product;
        $product->fill([
            'category_id' => $category->id,
            'name' => $group['product_name'],
            'slug' => $isNew ? $slug : $product->slug,
            'short_description' => $group['short_description'],
            'description' => $group['description'],
            'status' => $group['status'] ?? 'draft',
            'is_featured' => (bool) ($group['featured'] ?? false),
            'meta_title' => $group['meta_title'],
            'meta_description' => $group['meta_description'],
        ]);
        $product->save();

        $this->syncImportAttributes($product, $group);
        $this->syncImportVariants($product, $group, $import);

        return [$product, $isNew ? 'created' : 'updated'];
    }

    /**
     * @param  array<string, mixed>  $group
     */
    private function syncImportAttributes(Product $product, array $group): void
    {
        foreach (['brand', 'flavour'] as $slug) {
            $attribute = Attribute::query()->where('slug', $slug)->first();

            if ($attribute === null) {
                continue;
            }

            $value = $group[$slug] ?? null;
            $value = is_string($value) ? trim($value) : '';

            if ($value === '') {
                ProductAttributeValue::query()
                    ->where('product_id', $product->id)
                    ->where('attribute_id', $attribute->id)
                    ->delete();

                continue;
            }

            ProductAttributeValue::updateOrCreate(
                ['product_id' => $product->id, 'attribute_id' => $attribute->id],
                ['value' => $value, 'numeric_value' => null, 'boolean_value' => null],
            );
        }
    }

    /**
     * @param  array<string, mixed>  $group
     */
    private function syncImportVariants(Product $product, array $group, ProductImport $import): void
    {
        $groupDefs = $group['option_groups'] ?? [];
        $groupModels = [];
        $valueMaps = [];

        $existingGroups = $product->optionGroups()->get()->keyBy(fn (ProductOptionGroup $optionGroup): string => mb_strtolower($optionGroup->name));

        foreach ($groupDefs as $groupIndex => $definition) {
            $name = trim((string) ($definition['name'] ?? ''));
            $lowerName = mb_strtolower($name);
            $optionGroup = $existingGroups->get($lowerName);

            if ($optionGroup === null) {
                $optionGroup = new ProductOptionGroup(['product_id' => $product->id, 'name' => $name]);
            }

            $optionGroup->position = $groupIndex;
            $optionGroup->product_id = $product->id;
            $optionGroup->save();

            $existingValues = $optionGroup->values()->get()->keyBy(fn (ProductOptionValue $value): string => mb_strtolower($value->value));
            $map = [];

            foreach (array_values($definition['values'] ?? []) as $valueIndex => $rawValue) {
                $valueText = trim((string) $rawValue);

                if ($valueText === '') {
                    continue;
                }

                $lowerValue = mb_strtolower($valueText);
                $valueModel = $existingValues->get($lowerValue)
                    ?? new ProductOptionValue(['product_option_group_id' => $optionGroup->id, 'value' => $valueText]);

                $valueModel->product_option_group_id = $optionGroup->id;
                $valueModel->value = $valueText;
                $valueModel->position = $valueIndex;
                $valueModel->save();
                $map[$lowerValue] = $valueModel;
            }

            $groupModels[$groupIndex] = $optionGroup;
            $valueMaps[$groupIndex] = $map;
        }

        foreach (array_values($group['variants'] ?? []) as $variantIndex => $variantData) {
            $sku = trim((string) $variantData['sku']);
            $lowerSku = mb_strtolower($sku);

            $conflict = ProductVariant::query()
                ->whereRaw('lower(sku) = ?', [$lowerSku])
                ->where('product_id', '!=', $product->id)
                ->exists();

            if ($conflict) {
                throw new RuntimeException("SKU {$sku} is already used by another product.");
            }

            $existingVariant = ProductVariant::query()
                ->where('product_id', $product->id)
                ->whereRaw('lower(sku) = ?', [$lowerSku])
                ->first();

            $selectedPairs = [];
            $signatureParts = [];
            $optionLabels = [];
            $options = is_array($variantData['options'] ?? null) ? $variantData['options'] : [];

            if ($groupModels !== []) {
                if (count($options) !== count($groupDefs)) {
                    throw new RuntimeException("Variant {$sku} is missing option values.");
                }

                foreach ($groupModels as $groupIndex => $optionGroup) {
                    $raw = trim((string) ($options[$groupIndex] ?? ''));
                    $valueModel = $valueMaps[$groupIndex][mb_strtolower($raw)] ?? null;

                    if ($valueModel === null) {
                        throw new RuntimeException("Variant {$sku} has an unknown option value.");
                    }

                    $selectedPairs[] = [$optionGroup, $valueModel];
                    $signatureParts[] = $optionGroup->id.':'.$valueModel->id;
                    $optionLabels[] = $valueModel->value;
                }
            }

            $signature = $groupModels === [] ? '' : implode('|', $signatureParts);

            $collision = ProductVariant::query()
                ->where('product_id', $product->id)
                ->where('option_signature', $signature)
                ->when($existingVariant !== null, fn ($query) => $query->where('id', '!=', $existingVariant->id))
                ->exists();

            if ($collision) {
                throw new RuntimeException("Variant {$sku} conflicts with another variant’s option combination.");
            }

            $oldStock = $existingVariant?->stock;
            $variant = $existingVariant ?? new ProductVariant(['product_id' => $product->id]);

            $variant->fill([
                'name' => $optionLabels !== [] ? implode(' / ', $optionLabels) : null,
                'sku' => $sku,
                'price' => round((float) $variantData['price'], 2),
                'compare_at_price' => $variantData['compare_at_price'] !== null ? round((float) $variantData['compare_at_price'], 2) : null,
                'stock' => (int) $variantData['stock'],
                'is_active' => (bool) ($variantData['is_active'] ?? true),
                'option_signature' => $signature,
                'position' => $variantIndex,
            ]);
            $variant->product_id = $product->id;
            $variant->save();

            DB::table('product_variant_options')->where('product_variant_id', $variant->id)->delete();

            foreach ($selectedPairs as [$optionGroup, $valueModel]) {
                DB::table('product_variant_options')->insert([
                    'product_variant_id' => $variant->id,
                    'product_option_group_id' => $optionGroup->id,
                    'product_option_value_id' => $valueModel->id,
                ]);
            }

            if ($oldStock === null) {
                if ((int) $variant->stock > 0) {
                    StockMovement::record($variant, (int) $variant->stock, 'import', $import->user_id, "CSV import #{$import->id}");
                }
            } elseif ((int) $oldStock !== (int) $variant->stock) {
                StockMovement::record($variant, (int) $variant->stock - (int) $oldStock, 'import', $import->user_id, "CSV import #{$import->id}");
            }
        }
    }

    /**
     * @param  array<string, mixed>  $group
     */
    private function importImages(Product $product, array $group, ProductImport $import): void
    {
        $urls = $group['image_urls'] ?? [];

        if (! is_array($urls) || $urls === []) {
            return;
        }

        foreach ($urls as $url) {
            if (! is_string($url) || trim($url) === '') {
                continue;
            }

            if ($product->images()->where('source_url', $url)->exists()) {
                continue;
            }

            try {
                $contents = $this->downloader->download($url);
                $stored = $this->images->storeContents($contents, "catalogue/products/{$product->id}");
            } catch (Throwable $exception) {
                $this->recordError(
                    $import,
                    isset($group['first_row']) ? (int) $group['first_row'] : null,
                    'image_urls',
                    "Image {$url} was skipped: ".Str::limit($exception->getMessage(), 180),
                    'warning',
                );

                continue;
            }

            $hasPrimary = $product->images()->where('is_primary', true)->exists();
            $max = $product->images()->max('position');

            $product->images()->create([
                'path' => $stored['path'],
                'original_path' => $stored['original_path'],
                'alt_text' => $group['image_alt'] ?: $product->name,
                'width' => $stored['width'],
                'height' => $stored['height'],
                'position' => $max === null ? 0 : (int) $max + 1,
                'is_primary' => ! $hasPrimary,
                'source_url' => $url,
            ]);
        }
    }

    private function resolveCategory(string $name, ?Category $parent): Category
    {
        $name = trim($name);
        $slug = Str::slug($name);
        $lowerName = mb_strtolower($name);

        $query = Category::query()->where(function ($lookup) use ($lowerName, $slug): void {
            $lookup->whereRaw('lower(name) = ?', [$lowerName]);

            if ($slug !== '') {
                $lookup->orWhere('slug', $slug);
            }
        });

        if ($parent !== null) {
            $query->where('parent_id', $parent->id);
        } else {
            $query->whereNull('parent_id');
        }

        $existing = $query->first();

        if ($existing !== null) {
            return $existing;
        }

        $base = Str::limit($slug !== '' ? $slug : 'category', 100, '');
        $uniqueSlug = $base;
        $counter = 2;

        while (Category::query()->where('slug', $uniqueSlug)->exists()) {
            $uniqueSlug = Str::limit($base, 100 - strlen((string) $counter) - 1, '').'-'.$counter;
            $counter++;
        }

        $siblingsMax = Category::query()->where('parent_id', $parent?->id)->max('position');

        return Category::create([
            'parent_id' => $parent?->id,
            'name' => $name,
            'slug' => $uniqueSlug,
            'description' => null,
            'is_active' => true,
            'position' => $siblingsMax === null ? 0 : (int) $siblingsMax + 1,
        ]);
    }

    private function storedContents(ProductImport $import): ?string
    {
        $disk = Storage::disk('local');

        if (! $disk->exists($import->disk_path)) {
            return null;
        }

        $contents = $disk->get($import->disk_path);

        return is_string($contents) ? $contents : null;
    }

    private function recordError(ProductImport $import, ?int $rowNumber, ?string $column, string $message, string $severity = 'error'): void
    {
        ProductImportError::create([
            'product_import_id' => $import->id,
            'row_number' => $rowNumber,
            'column_name' => $column,
            'message' => Str::limit($message, 500),
            'severity' => $severity,
        ]);
    }

    private function safeMessage(Throwable $exception): string
    {
        if ($exception instanceof ValidationException) {
            $first = collect($exception->errors())->flatten()->first();

            if (is_string($first) && $first !== '') {
                return $first;
            }
        }

        return Str::limit($exception->getMessage() ?: 'The product could not be imported.', 400);
    }

    /**
     * @return array{row_number: ?int, column_name: ?string, message: string, severity: string}
     */
    private function errorRow(?int $rowNumber, ?string $column, string $message): array
    {
        return [
            'row_number' => $rowNumber,
            'column_name' => $column,
            'message' => $message,
            'severity' => 'error',
        ];
    }
}
