<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\ProductImage;
use App\Models\ProductImport;
use App\Models\ProductImportError;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Catalogue\ProductCsvParser;
use App\Support\CatalogueMedia;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CatalogueImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('local');
        Storage::fake('public');
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @param  list<string>|null  $columns
     */
    private function csv(array $rows, ?array $columns = null): string
    {
        $columns ??= ProductCsvParser::COLUMNS;
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $columns, ',', '"', '');

        foreach ($rows as $row) {
            $line = [];

            foreach ($columns as $column) {
                $line[] = (string) ($row[$column] ?? '');
            }

            fputcsv($handle, $line, ',', '"', '');
        }

        rewind($handle);
        $contents = stream_get_contents($handle);
        fclose($handle);

        return $contents === false ? '' : $contents;
    }

    private function csvFile(string $contents, string $name = 'products.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    /**
     * @return array<string, string>
     */
    private function productRow(array $overrides = []): array
    {
        return array_merge([
            'product_name' => 'Nebula Core Pod Kit',
            'product_slug' => 'nebula-core-pod-kit',
            'short_description' => 'Compact refillable pod kit.',
            'description' => 'Longer description for the Nebula Core Pod Kit.',
            'category' => 'Devices',
            'subcategory' => 'Pod Kits',
            'brand' => 'Nebula',
            'flavour' => 'Mango',
            'status' => 'published',
            'featured' => 'yes',
            'option_1_name' => '',
            'option_1_value' => '',
            'option_2_name' => '',
            'option_2_value' => '',
            'option_3_name' => '',
            'option_3_value' => '',
            'variant_sku' => 'NEB-CORE-10-BL',
            'variant_price' => '2500',
            'variant_compare_at_price' => '',
            'variant_stock' => '5',
            'variant_active' => 'yes',
            'image_urls' => '',
            'image_alt' => '',
            'meta_title' => 'Nebula Core Pod Kit',
            'meta_description' => 'Buy the Nebula Core Pod Kit in Nairobi.',
        ], $overrides);
    }

    private function previewCsv(User $admin, string $csv, string $mode = ProductImport::MODE_CREATE_ONLY): ProductImport
    {
        $response = $this->actingAs($admin)->post('/admin/imports/preview', [
            'file' => $this->csvFile($csv),
            'mode' => $mode,
        ]);

        $import = ProductImport::query()->orderByDesc('id')->firstOrFail();
        $response->assertRedirect(route('admin.imports.index', ['import' => $import->id]));

        return $import;
    }

    public function test_import_screen_and_template_download_are_available(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get('/admin/imports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/imports/index')
                ->has('imports.data', 0)
                ->where('selected_import', null)
                ->has('modes', 2)
                ->where('modes.0.value', ProductImport::MODE_CREATE_ONLY)
                ->where('modes.1.value', ProductImport::MODE_UPSERT)
                ->where('columns', ProductCsvParser::COLUMNS)
                ->where('template_url', route('admin.imports.template')));

        $response = $this->actingAs($admin)->get('/admin/imports/template');
        $response->assertOk();
        $this->assertStringContainsString('vape-circuit-product-import-template.csv', (string) $response->headers->get('Content-Disposition'));

        $contents = $response->streamedContent();
        $this->assertStringContainsString('product_name,product_slug,short_description,description,category,subcategory,brand,flavour,status,featured', $contents);
        $this->assertStringContainsString('variant_sku,variant_price,variant_compare_at_price,variant_stock,variant_active,image_urls,image_alt,meta_title,meta_description', $contents);
        $this->assertCount(count(ProductCsvParser::COLUMNS), str_getcsv(trim($contents), ',', '"', ''));
    }

    public function test_preview_validates_uploaded_file_and_summarises_grouped_variants(): void
    {
        $admin = $this->admin();

        $csv = $this->csv([
            $this->productRow(['option_1_name' => 'Strength', 'option_1_value' => '10mg', 'option_2_name' => 'Colour', 'option_2_value' => 'Blue', 'variant_sku' => 'NEB-10-BL', 'variant_price' => '2500']),
            $this->productRow(['option_1_name' => 'Strength', 'option_1_value' => '10mg', 'option_2_name' => 'Colour', 'option_2_value' => 'Red', 'variant_sku' => 'NEB-10-RD', 'variant_price' => '2500', 'variant_stock' => '0']),
            $this->productRow(['option_1_name' => 'Strength', 'option_1_value' => '20mg', 'option_2_name' => 'Colour', 'option_2_value' => 'Blue', 'variant_sku' => 'NEB-20-BL', 'variant_price' => '2700', 'variant_compare_at_price' => '3000', 'variant_stock' => '3']),
            $this->productRow([
                'product_name' => 'Frost Mint 30ml',
                'product_slug' => 'frost-mint-30ml',
                'category' => 'E-Liquids',
                'subcategory' => '',
                'brand' => 'Frost',
                'flavour' => 'Mint',
                'variant_sku' => 'FROST-30',
                'variant_price' => '1200',
                'variant_stock' => '8',
                'option_1_name' => '',
                'option_2_name' => '',
                'meta_title' => '',
                'meta_description' => '',
            ]),
        ]);

        $import = $this->previewCsv($admin, $csv);
        $import->refresh();

        $this->assertSame(ProductImport::STATUS_PREVIEWED, $import->status);
        $this->assertSame(4, $import->total_rows);
        $this->assertSame(2, $import->product_count);
        $this->assertSame(0, $import->errors_count);
        $this->assertSame($admin->id, $import->user_id);
        $this->assertSame('products.csv', $import->filename);
        $this->assertTrue($import->isRunnable());
        Storage::disk('local')->assertExists($import->disk_path);
        $this->assertSame(0, ProductImportError::query()->where('product_import_id', $import->id)->count());

        $this->actingAs($admin)
            ->get("/admin/imports?import={$import->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/imports/index')
                ->where('imports.data.0.id', $import->id)
                ->where('imports.data.0.status', ProductImport::STATUS_PREVIEWED)
                ->where('imports.data.0.can_run', true)
                ->where('imports.data.0.mode', ProductImport::MODE_CREATE_ONLY)
                ->where('imports.data.0.errors_count', 0)
                ->where('imports.data.0.error_report_url', null)
                ->where('selected_import.id', $import->id)
                ->where('selected_import.sample_products.0.name', 'Nebula Core Pod Kit')
                ->where('selected_import.sample_products.0.slug', 'nebula-core-pod-kit')
                ->where('selected_import.sample_products.0.category', 'Devices / Pod Kits')
                ->where('selected_import.sample_products.0.variants', 3)
                ->where('selected_import.sample_products.0.option_groups', ['Strength', 'Colour'])
                ->where('selected_import.sample_products.0.featured', true)
                ->where('selected_import.sample_products.0.status', 'published')
                ->where('selected_import.sample_products.1.variants', 1)
                ->where('selected_import.sample_products.1.category', 'E-Liquids')
                ->has('selected_import.errors', 0));

        // Non-CSV uploads and invalid modes are rejected before creating an import.
        $this->actingAs($admin)
            ->from('/admin/imports')
            ->post('/admin/imports/preview', [
                'file' => $this->csvFile('not a csv', 'products.pdf'),
                'mode' => ProductImport::MODE_CREATE_ONLY,
            ])
            ->assertSessionHasErrors('file');

        $this->actingAs($admin)
            ->from('/admin/imports')
            ->post('/admin/imports/preview', [
                'file' => $this->csvFile($csv),
                'mode' => 'replace-everything',
            ])
            ->assertSessionHasErrors('mode');

        $this->assertSame(1, ProductImport::query()->count());
    }

    public function test_malformed_files_are_flagged_as_invalid_with_error_rows(): void
    {
        $admin = $this->admin();

        // Missing required columns.
        $missing = $this->previewCsv($admin, $this->csv([
            ['product_name' => 'Thing', 'category' => 'Devices'],
        ], ['product_name', 'category']));

        $this->assertSame(ProductImport::STATUS_INVALID, $missing->status);
        $this->assertFalse($missing->isRunnable());
        $this->assertSame(0, $missing->total_rows);
        $this->assertSame(0, $missing->product_count);
        $this->assertSame(
            'Missing required column(s): variant_sku, variant_price.',
            $missing->errors()->firstOrFail()->message,
        );

        // Empty file.
        $empty = $this->previewCsv($admin, "  \n");
        $this->assertSame(ProductImport::STATUS_INVALID, $empty->status);
        $this->assertSame('The CSV file is empty.', $empty->errors()->firstOrFail()->message);

        // Row-level validation problems across several products.
        $badRows = [
            $this->productRow([
                'product_name' => 'Price Problem',
                'product_slug' => 'price-problem',
                'category' => 'Devices',
                'subcategory' => '',
                'variant_sku' => 'PRICE-1',
                'variant_price' => '2000',
                'variant_compare_at_price' => '1500',
            ]),
            $this->productRow([
                'product_name' => 'Bad Numbers',
                'product_slug' => 'bad-numbers',
                'category' => 'Devices',
                'subcategory' => '',
                'variant_sku' => 'BAD-2',
                'variant_price' => 'abc',
                'variant_stock' => '-2',
                'variant_active' => 'maybe',
                'status' => 'archived',
                'featured' => 'maybe',
                'image_urls' => 'ftp://example.com/image.jpg',
            ]),
            $this->productRow([
                'product_name' => 'Dup Product',
                'product_slug' => 'dup-product',
                'category' => 'Devices',
                'subcategory' => '',
                'option_1_name' => 'Strength',
                'option_1_value' => '10mg',
                'variant_sku' => 'DUP-SKU',
                'variant_price' => '1000',
            ]),
            $this->productRow([
                'product_name' => 'Dup Product',
                'product_slug' => 'dup-product',
                'category' => '',
                'subcategory' => '',
                'option_1_name' => 'Strength',
                'option_1_value' => '10mg',
                'variant_sku' => 'DUP-SKU',
                'variant_price' => '1000',
            ]),
            $this->productRow([
                'product_name' => 'Two Variants No Options',
                'product_slug' => 'two-variants-no-options',
                'category' => 'Devices',
                'subcategory' => '',
                'variant_sku' => 'NOOPT-1',
                'variant_price' => '1000',
            ]),
            $this->productRow([
                'product_name' => 'Two Variants No Options',
                'product_slug' => 'two-variants-no-options',
                'category' => 'Devices',
                'subcategory' => '',
                'variant_sku' => 'NOOPT-2',
                'variant_price' => '1000',
            ]),
            $this->productRow([
                'product_name' => 'Bad Option',
                'product_slug' => 'bad-option',
                'category' => '',
                'subcategory' => '',
                'option_1_name' => 'Strength',
                'option_1_value' => '',
                'variant_sku' => 'OPT-1',
                'variant_price' => '1000',
            ]),
        ];

        $import = $this->previewCsv($admin, $this->csv($badRows));
        $import->refresh();

        $this->assertSame(ProductImport::STATUS_INVALID, $import->status);
        $errors = $import->errors()->get();
        $this->assertSame(count($errors), $import->errors_count);
        $this->assertGreaterThan(0, $import->errors_count);

        $messagesByColumn = [];

        foreach ($errors as $error) {
            $messagesByColumn[$error->column_name ?? 'none'][] = $error->message;
        }

        $joined = fn (string $column): string => implode(' | ', $messagesByColumn[$column] ?? []);

        $this->assertStringContainsString('Compare-at price should be higher than the selling price.', $joined('variant_compare_at_price'));
        $this->assertStringContainsString('Status must be draft or published.', $joined('status'));
        $this->assertStringContainsString('Featured must be yes or no', $joined('featured'));
        $this->assertStringContainsString('Invalid image URL: ftp://example.com/image.jpg', $joined('image_urls'));
        $this->assertStringContainsString('Price must be a number of zero or more.', $joined('variant_price'));
        $this->assertStringContainsString('Stock must be a whole number of zero or more.', $joined('variant_stock'));
        $this->assertStringContainsString('Active must be yes or no', $joined('variant_active'));
        $this->assertStringContainsString('This SKU appears more than once for this product.', $joined('variant_sku'));
        $this->assertStringContainsString('This option combination appears more than once for this product.', $joined('option_1_value'));
        $this->assertStringContainsString('Multiple variants for one product need option fields', $joined('variant_sku'));
        $this->assertStringContainsString('Category is required.', $joined('category'));
        $this->assertStringContainsString('Both option name and option value are required.', $joined('option_1_name'));
        $this->assertStringContainsString('No valid variant rows were found for this product.', $joined('none'));

        $this->assertDatabaseMissing('products', ['slug' => 'price-problem']);

        $this->actingAs($admin)
            ->get("/admin/imports?import={$import->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('selected_import.can_run', false)
                ->where('selected_import.error_report_url', route('admin.imports.errors', $import))
                ->has('selected_import.errors', min(100, $import->errors_count)));

        // A queued attempt to run an invalid import is ignored by the service.
        $this->actingAs($admin)
            ->from("/admin/imports?import={$import->id}")
            ->post("/admin/imports/{$import->id}/run")
            ->assertRedirect("/admin/imports?import={$import->id}")
            ->assertSessionHas('error', 'This import has already been run or could not be validated.');

        $this->assertSame(ProductImport::STATUS_INVALID, $import->fresh()->status);
        $this->assertSame(0, Product::query()->count());
    }

    public function test_create_only_and_upsert_modes_enforce_existing_slugs_and_skus(): void
    {
        $admin = $this->admin();

        $existing = Product::factory()->withoutDefaultVariant()->create([
            'name' => 'Existing Product',
            'slug' => 'existing-product',
        ]);
        ProductVariant::factory()->create([
            'product_id' => $existing->id,
            'sku' => 'EXIST-1',
            'price' => 2000,
            'stock' => 3,
        ]);

        $rowFor = fn (string $slug, string $sku): string => $this->csv([
            $this->productRow([
                'product_name' => str($slug)->replace('-', ' ')->title()->toString(),
                'product_slug' => $slug,
                'category' => 'Devices',
                'subcategory' => '',
                'variant_sku' => $sku,
                'variant_price' => '1900',
            ]),
        ]);

        // Create-only refuses an existing product slug.
        $slugConflict = $this->previewCsv($admin, $rowFor('existing-product', 'BRAND-NEW-SKU'));
        $this->assertSame(ProductImport::STATUS_INVALID, $slugConflict->status);
        $this->assertSame(
            'A product with this slug already exists. Use upsert mode to update it.',
            $slugConflict->errors()->where('column_name', 'product_slug')->firstOrFail()->message,
        );

        // Create-only refuses an SKU that already exists elsewhere.
        $skuConflict = $this->previewCsv($admin, $rowFor('fresh-product', 'EXIST-1'));
        $this->assertSame(ProductImport::STATUS_INVALID, $skuConflict->status);
        $this->assertSame(
            'SKU EXIST-1 already exists in the catalogue.',
            $skuConflict->errors()->where('column_name', 'variant_sku')->firstOrFail()->message,
        );

        // Upsert allows the existing product to keep its own SKU.
        $upsertOwn = $this->previewCsv($admin, $rowFor('existing-product', 'EXIST-1'), ProductImport::MODE_UPSERT);
        $this->assertSame(ProductImport::STATUS_PREVIEWED, $upsertOwn->status);
        $this->assertSame(0, $upsertOwn->errors_count);

        // Upsert still refuses an SKU that belongs to a different product.
        $upsertOther = $this->previewCsv($admin, $rowFor('different-product', 'EXIST-1'), ProductImport::MODE_UPSERT);
        $this->assertSame(ProductImport::STATUS_INVALID, $upsertOther->status);
        $this->assertSame(
            'SKU EXIST-1 is already used by another product.',
            $upsertOther->errors()->where('column_name', 'variant_sku')->firstOrFail()->message,
        );

        // The same SKU cannot appear in two different products in one file.
        $duplicateInFile = $this->previewCsv($admin, $this->csv([
            $this->productRow(['product_name' => 'First Fresh', 'product_slug' => 'first-fresh', 'category' => 'Devices', 'subcategory' => '', 'variant_sku' => 'SHARED-SKU']),
            $this->productRow(['product_name' => 'Second Fresh', 'product_slug' => 'second-fresh', 'category' => 'Devices', 'subcategory' => '', 'variant_sku' => 'SHARED-SKU']),
        ]));

        $this->assertSame(ProductImport::STATUS_INVALID, $duplicateInFile->status);
        $this->assertStringContainsString(
            'SKU SHARED-SKU appears more than once in this file.',
            $duplicateInFile->errors()->pluck('message')->implode(' | '),
        );

        // Running a create-only import after the product appears is blocked per product row.
        $valid = $this->previewCsv($admin, $rowFor('late-product', 'LATE-1'));
        $this->assertSame(ProductImport::STATUS_PREVIEWED, $valid->status);
        Product::factory()->withoutDefaultVariant()->create(['slug' => 'late-product', 'name' => 'Late Product']);

        $this->actingAs($admin)->post("/admin/imports/{$valid->id}/run");
        $valid->refresh();

        $this->assertSame(ProductImport::STATUS_FAILED, $valid->status);
        $this->assertSame(1, $valid->failed_count);
        $this->assertSame(0, $valid->created_count);
        $this->assertStringContainsString('A product with this slug already exists.', $valid->errors()->pluck('message')->implode(' | '));

        $this->actingAs($admin)
            ->from('/admin/imports')
            ->post("/admin/imports/{$valid->id}/run")
            ->assertSessionHas('error', 'This import has already been run or could not be validated.');
    }

    public function test_running_a_create_only_import_creates_the_full_product_catalogue(): void
    {
        $admin = $this->admin();

        $base = [
            'option_1_name' => 'Strength',
            'option_1_value' => '10mg',
            'option_2_name' => 'Colour',
            'option_2_value' => 'Blue',
        ];

        $csv = $this->csv([
            $this->productRow([...$base, 'variant_sku' => 'NEB-10-BL', 'variant_price' => '2500', 'variant_compare_at_price' => '3000', 'variant_stock' => '5']),
            $this->productRow([...$base, 'option_2_value' => 'Red', 'variant_sku' => 'NEB-10-RD', 'variant_price' => '2500', 'variant_stock' => '0']),
            $this->productRow([...$base, 'option_1_value' => '20mg', 'variant_sku' => 'NEB-20-BL', 'variant_price' => '2700', 'variant_stock' => '3', 'variant_active' => 'no']),
        ]);

        $import = $this->previewCsv($admin, $csv);
        $this->assertSame(ProductImport::STATUS_PREVIEWED, $import->status);

        $response = $this->actingAs($admin)->post("/admin/imports/{$import->id}/run");
        $response->assertRedirect(route('admin.imports.index', ['import' => $import->id]));
        $response->assertSessionHas('success', 'Import finished.');

        $import->refresh();
        $this->assertSame(ProductImport::STATUS_COMPLETED, $import->status);
        $this->assertSame(1, $import->created_count);
        $this->assertSame(0, $import->updated_count);
        $this->assertSame(0, $import->failed_count);
        $this->assertSame(0, $import->errors_count);
        $this->assertNotNull($import->started_at);
        $this->assertNotNull($import->finished_at);
        $this->assertFalse($import->isRunnable());

        $product = Product::query()->where('slug', 'nebula-core-pod-kit')->firstOrFail();
        $this->assertSame('Nebula Core Pod Kit', $product->name);
        $this->assertSame('Compact refillable pod kit.', $product->short_description);
        $this->assertSame('Longer description for the Nebula Core Pod Kit.', $product->description);
        $this->assertSame(Product::STATUS_PUBLISHED, $product->status);
        $this->assertTrue($product->is_featured);
        $this->assertSame('Nebula Core Pod Kit', $product->meta_title);
        $this->assertSame('Buy the Nebula Core Pod Kit in Nairobi.', $product->meta_description);

        $devices = Category::query()->where('slug', 'devices')->firstOrFail();
        $pods = Category::query()->where('slug', 'pod-kits')->firstOrFail();
        $this->assertNull($devices->parent_id);
        $this->assertTrue($devices->is_active);
        $this->assertSame($devices->id, $pods->parent_id);
        $this->assertSame($pods->id, $product->category_id);

        $brand = Attribute::query()->where('slug', 'brand')->firstOrFail();
        $flavour = Attribute::query()->where('slug', 'flavour')->firstOrFail();
        $attributes = ProductAttributeValue::query()->where('product_id', $product->id)->get()->keyBy('attribute_id');
        $this->assertSame('Nebula', $attributes[$brand->id]->value);
        $this->assertSame('Mango', $attributes[$flavour->id]->value);

        $groups = $product->optionGroups()->with('values')->get();
        $this->assertCount(2, $groups);
        $this->assertSame('Strength', $groups[0]->name);
        $this->assertSame(['10mg', '20mg'], $groups[0]->values->pluck('value')->all());
        $this->assertSame('Colour', $groups[1]->name);
        $this->assertSame(['Blue', 'Red'], $groups[1]->values->pluck('value')->all());

        $variants = $product->variants()->with('optionValues')->get()->keyBy('sku');
        $this->assertCount(3, $variants);
        $this->assertSame(3, $variants->pluck('option_signature')->unique()->count());

        $first = $variants['NEB-10-BL'];
        $this->assertSame('10mg / Blue', $first->name);
        $this->assertSame('2500.00', (string) $first->price);
        $this->assertSame('3000.00', (string) $first->compare_at_price);
        $this->assertSame(5, $first->stock);
        $this->assertTrue($first->is_active);
        $this->assertCount(2, $first->optionValues);

        $second = $variants['NEB-10-RD'];
        $this->assertSame(0, $second->stock);
        $this->assertTrue($second->is_active);

        $third = $variants['NEB-20-BL'];
        $this->assertSame('2700.00', (string) $third->price);
        $this->assertSame(3, $third->stock);
        $this->assertFalse($third->is_active);
        $this->assertCount(2, $third->optionValues);

        $movements = StockMovement::query()
            ->whereIn('product_variant_id', $variants->pluck('id'))
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $movements);
        $this->assertSame(['import'], $movements->pluck('reason')->unique()->values()->all());
        $this->assertSame("CSV import #{$import->id}", $movements[0]->note);
        $this->assertSame($admin->id, $movements[0]->user_id);
        $this->assertEqualsCanonicalizing([5, 3], $movements->pluck('stock_after')->all());

        $this->actingAs($admin)
            ->get("/admin/imports?import={$import->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('imports.data.0.status', ProductImport::STATUS_COMPLETED)
                ->where('imports.data.0.created_count', 1)
                ->where('imports.data.0.can_run', false)
                ->where('selected_import.status', ProductImport::STATUS_COMPLETED));

        $this->get('/shop')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Shop')
                ->where('products.data.0.slug', 'nebula-core-pod-kit')
                ->where('products.data.0.price.label', 'KES 2,500'));

        $this->get('/products/nebula-core-pod-kit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Product')
                ->where('product.name', 'Nebula Core Pod Kit')
                ->has('product.variants', 2));
    }

    public function test_upsert_import_updates_existing_products_and_variants_in_place(): void
    {
        $admin = $this->admin();

        $firstCsv = $this->csv([
            $this->productRow([
                'product_name' => 'Existing Product',
                'product_slug' => 'existing-product',
                'category' => 'Devices',
                'subcategory' => '',
                'brand' => 'OldBrand',
                'status' => 'published',
                'featured' => 'no',
                'option_1_name' => 'Strength',
                'option_1_value' => '10mg',
                'variant_sku' => 'UP-10',
                'variant_price' => '2000',
                'variant_stock' => '4',
            ]),
            $this->productRow([
                'product_name' => 'Existing Product',
                'product_slug' => 'existing-product',
                'category' => 'Devices',
                'subcategory' => '',
                'brand' => 'OldBrand',
                'status' => 'published',
                'featured' => 'no',
                'option_1_name' => 'Strength',
                'option_1_value' => '20mg',
                'variant_sku' => 'UP-20',
                'variant_price' => '2200',
                'variant_stock' => '1',
            ]),
        ]);

        $first = $this->previewCsv($admin, $firstCsv);
        $this->actingAs($admin)->post("/admin/imports/{$first->id}/run")->assertRedirect();
        $this->assertSame(ProductImport::STATUS_COMPLETED, $first->fresh()->status);

        $product = Product::query()->where('slug', 'existing-product')->firstOrFail();
        $initialVariants = $product->variants()->get()->keyBy('sku');
        $this->assertCount(2, $initialVariants);

        $secondCsv = $this->csv([
            $this->productRow([
                'product_name' => 'Existing Product',
                'product_slug' => 'existing-product',
                'short_description' => 'Updated summary from CSV.',
                'description' => 'Updated description from CSV.',
                'category' => 'Devices',
                'subcategory' => '',
                'brand' => 'NewBrand',
                'flavour' => 'Mint',
                'status' => 'draft',
                'featured' => 'yes',
                'option_1_name' => 'Strength',
                'option_1_value' => '10mg',
                'variant_sku' => 'UP-10',
                'variant_price' => '2100',
                'variant_stock' => '6',
                'meta_title' => 'Updated meta title',
                'meta_description' => 'Updated meta description',
            ]),
            $this->productRow([
                'product_name' => 'Existing Product',
                'product_slug' => 'existing-product',
                'short_description' => 'Updated summary from CSV.',
                'description' => 'Updated description from CSV.',
                'category' => 'Devices',
                'subcategory' => '',
                'brand' => 'NewBrand',
                'flavour' => 'Mint',
                'status' => 'draft',
                'featured' => 'yes',
                'option_1_name' => 'Strength',
                'option_1_value' => '30mg',
                'variant_sku' => 'UP-30',
                'variant_price' => '2400',
                'variant_stock' => '2',
                'meta_title' => 'Updated meta title',
                'meta_description' => 'Updated meta description',
            ]),
        ]);

        $second = $this->previewCsv($admin, $secondCsv, ProductImport::MODE_UPSERT);
        $this->assertSame(ProductImport::STATUS_PREVIEWED, $second->status);

        $this->actingAs($admin)->post("/admin/imports/{$second->id}/run")->assertRedirect();
        $second->refresh();

        $this->assertSame(ProductImport::STATUS_COMPLETED, $second->status);
        $this->assertSame(0, $second->created_count);
        $this->assertSame(1, $second->updated_count);
        $this->assertSame(0, $second->failed_count);
        $this->assertSame(0, $second->errors_count);

        $this->assertSame(1, Product::query()->where('slug', 'existing-product')->count());
        $product->refresh();
        $this->assertSame('Existing Product', $product->name);
        $this->assertSame('Updated summary from CSV.', $product->short_description);
        $this->assertSame('Updated description from CSV.', $product->description);
        $this->assertSame(Product::STATUS_DRAFT, $product->status);
        $this->assertTrue($product->is_featured);
        $this->assertSame('Updated meta title', $product->meta_title);
        $this->assertSame('Updated meta description', $product->meta_description);
        $this->assertSame('existing-product', $product->slug);

        $brand = Attribute::query()->where('slug', 'brand')->firstOrFail();
        $brandValue = ProductAttributeValue::query()->where('product_id', $product->id)->where('attribute_id', $brand->id)->firstOrFail();
        $this->assertSame('NewBrand', $brandValue->value);

        $variants = $product->variants()->get()->keyBy('sku');
        $this->assertCount(3, $variants);
        $this->assertSame($initialVariants['UP-10']->id, $variants['UP-10']->id);
        $this->assertSame('2100.00', (string) $variants['UP-10']->price);
        $this->assertSame(6, $variants['UP-10']->stock);
        $this->assertSame($initialVariants['UP-20']->id, $variants['UP-20']->id);
        $this->assertSame(1, $variants['UP-20']->stock);
        $this->assertSame('2400.00', (string) $variants['UP-30']->price);
        $this->assertSame(2, $variants['UP-30']->stock);

        $strength = $product->optionGroups()->where('name', 'Strength')->firstOrFail();
        $this->assertSame(['10mg', '20mg', '30mg'], $strength->values()->orderBy('position')->pluck('value')->all());

        $movement = StockMovement::query()
            ->where('product_variant_id', $variants['UP-10']->id)
            ->where('reason', 'import')
            ->orderByDesc('id')
            ->firstOrFail();
        $this->assertSame(2, $movement->quantity);
        $this->assertSame(6, $movement->stock_after);
        $this->assertSame("CSV import #{$second->id}", $movement->note);

        $newMovement = StockMovement::query()
            ->where('product_variant_id', $variants['UP-30']->id)
            ->firstOrFail();
        $this->assertSame(2, $newMovement->quantity);
        $this->assertSame('import', $newMovement->reason);

        // Re-running the same upsert does not create a duplicate product or extra movement.
        $movedBefore = StockMovement::query()->count();
        $third = $this->previewCsv($admin, $secondCsv, ProductImport::MODE_UPSERT);
        $this->actingAs($admin)->post("/admin/imports/{$third->id}/run")->assertRedirect();
        $this->assertSame(ProductImport::STATUS_COMPLETED, $third->fresh()->status);
        $this->assertSame(1, Product::query()->where('slug', 'existing-product')->count());
        $this->assertSame(3, $product->variants()->count());
        $this->assertSame($movedBefore, StockMovement::query()->count());
    }

    public function test_import_downloads_validated_images_and_records_warnings_for_blocked_ones(): void
    {
        $admin = $this->admin();
        $upload = UploadedFile::fake()->image('device.png', 800, 600);
        $png = file_get_contents($upload->getRealPath());

        Http::fake([
            'http://93.184.216.34/good.png' => Http::response($png, 200, ['Content-Type' => 'image/png']),
            'http://93.184.216.34/not-image.png' => Http::response('plain text', 200, ['Content-Type' => 'text/plain']),
            'http://93.184.216.34/missing.png' => Http::response('', 404),
        ]);

        $csv = $this->csv([
            $this->productRow([
                'image_urls' => 'http://93.184.216.34/good.png | http://127.0.0.1/secret.png | http://93.184.216.34/not-image.png | http://93.184.216.34/missing.png',
                'image_alt' => 'Nebula Core device photo',
            ]),
        ]);

        $import = $this->previewCsv($admin, $csv);
        $this->assertSame(ProductImport::STATUS_PREVIEWED, $import->status);
        $this->assertSame(0, $import->errors_count);

        $this->actingAs($admin)->post("/admin/imports/{$import->id}/run")->assertRedirect();
        $import->refresh();

        $this->assertSame(ProductImport::STATUS_COMPLETED_WITH_ERRORS, $import->status);
        $this->assertSame(1, $import->created_count);
        $this->assertSame(0, $import->failed_count);
        $this->assertSame(3, $import->errors_count);

        $this->assertSame([
            'http://93.184.216.34/good.png',
            'http://93.184.216.34/not-image.png',
            'http://93.184.216.34/missing.png',
        ], Http::recorded()->map(fn (array $pair): string => $pair[0]->url())->all());
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '127.0.0.1'));

        $product = Product::query()->where('slug', 'nebula-core-pod-kit')->firstOrFail();
        $images = ProductImage::query()->where('product_id', $product->id)->get();
        $this->assertCount(1, $images);

        $image = $images->first();
        $this->assertSame('http://93.184.216.34/good.png', $image->source_url);
        $this->assertSame('Nebula Core device photo', $image->alt_text);
        $this->assertTrue($image->is_primary);
        $this->assertSame(0, $image->position);
        $this->assertSame(800, $image->width);
        $this->assertSame(600, $image->height);
        $this->assertStringEndsWith('-original.png', $image->original_path);
        Storage::disk('public')->assertExists($image->original_path);

        foreach (CatalogueMedia::widths() as $width) {
            Storage::disk('public')->assertExists(CatalogueMedia::derivativePath($image->path, $width, 'jpg'));
            Storage::disk('public')->assertExists(CatalogueMedia::derivativePath($image->path, $width, 'webp'));
        }

        $warnings = ProductImportError::query()->where('product_import_id', $import->id)->orderBy('id')->get();
        $this->assertSame(['warning', 'warning', 'warning'], $warnings->pluck('severity')->all());
        $this->assertSame(['image_urls', 'image_urls', 'image_urls'], $warnings->pluck('column_name')->all());
        $this->assertStringContainsString('http://127.0.0.1/secret.png was skipped', $warnings[0]->message);
        $this->assertStringContainsString('Private or reserved image hosts are not allowed.', $warnings[0]->message);
        $this->assertStringContainsString('not-image.png was skipped', $warnings[1]->message);
        $this->assertStringContainsString('The URL did not return an image.', $warnings[1]->message);
        $this->assertStringContainsString('missing.png was skipped', $warnings[2]->message);
        $this->assertStringContainsString('HTTP 404', $warnings[2]->message);
        $this->assertSame(2, $warnings[1]->row_number);

        $this->get('/products/nebula-core-pod-kit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Product')
                ->where('product.images.0.alt', 'Nebula Core device photo')
                ->where('product.images.0.is_primary', true));

        // Upserting the same file again skips images already attached by source URL.
        $rerun = $this->previewCsv($admin, $csv, ProductImport::MODE_UPSERT);
        $this->actingAs($admin)->post("/admin/imports/{$rerun->id}/run")->assertRedirect();
        $this->assertSame(1, ProductImage::query()->where('product_id', $product->id)->count());
        $this->assertSame(5, Http::recorded()->count());
    }

    public function test_error_report_download_escapes_csv_formulas_and_history_is_paginated(): void
    {
        $admin = $this->admin();

        $import = ProductImport::factory()->create([
            'user_id' => $admin->id,
            'filename' => 'risky.csv',
            'status' => ProductImport::STATUS_INVALID,
            'errors_count' => 3,
            'total_rows' => 3,
            'product_count' => 3,
        ]);

        foreach ([
            ['product_import_id' => $import->id, 'row_number' => 2, 'column_name' => '=cmd', 'message' => '=HYPERLINK("http://evil.example")', 'severity' => 'error'],
            ['product_import_id' => $import->id, 'row_number' => 3, 'column_name' => 'variant_price', 'message' => '+1+1', 'severity' => 'warning'],
            ['product_import_id' => $import->id, 'row_number' => 4, 'column_name' => 'variant_sku', 'message' => '-2-2', 'severity' => 'error'],
        ] as $row) {
            ProductImportError::query()->create($row);
        }

        $response = $this->actingAs($admin)->get("/admin/imports/{$import->id}/errors");
        $response->assertOk();
        $this->assertStringContainsString("import-{$import->id}-errors.csv", (string) $response->headers->get('Content-Disposition'));

        $lines = array_values(array_filter(preg_split('/\r\n|\n|\r/', trim($response->streamedContent())) ?: []));
        $this->assertCount(4, $lines);
        $this->assertSame(['row_number', 'column_name', 'severity', 'message'], str_getcsv($lines[0], ',', '"', ''));

        $first = str_getcsv($lines[1], ',', '"', '');
        $this->assertSame('2', $first[0]);
        $this->assertSame("'=cmd", $first[1]);
        $this->assertSame('error', $first[2]);
        $this->assertSame("'=HYPERLINK(\"http://evil.example\")", $first[3]);

        $second = str_getcsv($lines[2], ',', '"', '');
        $this->assertSame('3', $second[0]);
        $this->assertSame('variant_price', $second[1]);
        $this->assertSame('warning', $second[2]);
        $this->assertSame("'+1+1", $second[3]);

        $third = str_getcsv($lines[3], ',', '"', '');
        $this->assertSame("'-2-2", $third[3]);

        // History lists newest first and defaults to 20 rows per page.
        ProductImport::factory()->count(13)->create(['user_id' => $admin->id, 'status' => ProductImport::STATUS_COMPLETED]);

        $this->actingAs($admin)
            ->get('/admin/imports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/imports/index')
                ->has('imports.data', 14)
                ->where('imports.total', 14)
                ->where('imports.per_page', 20)
                ->where('imports.last_page', 1)
                ->where('selected_import', null)
                ->where('imports.data.0.id', ProductImport::query()->max('id')));

        $this->actingAs($admin)
            ->get('/admin/imports?per_page=10')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('imports.data', 10)
                ->where('imports.per_page', 10)
                ->where('imports.total', 14)
                ->where('imports.last_page', 2));

        $this->actingAs($admin)
            ->get('/admin/imports?per_page=10&page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('imports.data', 4)
                ->where('imports.current_page', 2)
                ->where('imports.data.3.id', $import->id));

        $this->actingAs($admin)
            ->get('/admin/imports?per_page=all')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('imports.data', 14)
                ->where('imports.last_page', 1));

        $this->actingAs($admin)
            ->get("/admin/imports?import={$import->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('selected_import.id', $import->id)
                ->where('selected_import.filename', 'risky.csv')
                ->where('selected_import.error_report_url', route('admin.imports.errors', $import))
                ->has('selected_import.errors', 3)
                ->where('selected_import.errors.0.row_number', 2)
                ->where('selected_import.errors.0.column_name', '=cmd')
                ->where('selected_import.errors.0.severity', 'error')
                ->has('selected_import.sample_products', 0));
    }

    public function test_two_hundred_product_import_runs_in_chunks_within_a_reasonable_time(): void
    {
        $admin = $this->admin();

        $columns = ProductCsvParser::COLUMNS;
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $columns, ',', '"', '');

        for ($i = 1; $i <= 200; $i++) {
            $row = $this->productRow([
                'product_name' => 'Bulk Import Product '.$i,
                'product_slug' => 'bulk-import-product-'.$i,
                'short_description' => 'Batch imported product number '.$i.'.',
                'description' => 'Imported for the 200 product performance check.',
                'category' => $i % 2 === 0 ? 'Devices' : 'E-Liquids',
                'subcategory' => '',
                'brand' => $i % 3 === 0 ? 'Nebula' : 'Frost',
                'flavour' => $i % 5 === 0 ? 'Mango' : 'Mint',
                'status' => $i % 10 === 0 ? 'draft' : 'published',
                'featured' => $i % 25 === 0 ? 'yes' : 'no',
                'variant_sku' => 'BULK-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'variant_price' => (string) (1000 + $i * 10),
                'variant_stock' => (string) ($i % 7 === 0 ? 0 : ($i % 20) + 1),
                'meta_title' => '',
                'meta_description' => '',
            ]);

            fputcsv($handle, array_map(fn (string $column): string => $row[$column] ?? '', $columns), ',', '"', '');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        config()->set('catalogue.import_chunk_size', 25);

        $previewStarted = microtime(true);
        $import = $this->previewCsv($admin, $csv);
        $previewMs = (microtime(true) - $previewStarted) * 1000;

        $this->assertSame(ProductImport::STATUS_PREVIEWED, $import->status);
        $this->assertSame(200, $import->total_rows);
        $this->assertSame(200, $import->product_count);
        $this->assertSame(0, $import->errors_count);

        $runStarted = microtime(true);
        $this->actingAs($admin)->post("/admin/imports/{$import->id}/run")->assertRedirect();
        $runMs = (microtime(true) - $runStarted) * 1000;
        $import->refresh();

        fwrite(STDERR, sprintf("\n[import timing] 200 products: preview %.0f ms, run %.0f ms\n", $previewMs, $runMs));

        $this->assertSame(ProductImport::STATUS_COMPLETED, $import->status);
        $this->assertSame(200, $import->created_count);
        $this->assertSame(0, $import->failed_count);
        $this->assertSame(0, $import->errors_count);
        $this->assertSame(200, Product::query()->count());
        $this->assertSame(200, ProductVariant::query()->count());
        $this->assertSame(2, Category::query()->whereNull('parent_id')->count());
        $this->assertSame(400, ProductAttributeValue::query()->where('value', '!=', '')->count());
        $this->assertDatabaseHas('products', ['slug' => 'bulk-import-product-1', 'status' => 'published']);
        $this->assertDatabaseHas('products', ['slug' => 'bulk-import-product-10', 'status' => 'draft']);
        $this->assertDatabaseHas('product_variants', ['sku' => 'BULK-0001', 'stock' => 2]);

        $this->assertLessThan(120000, $runMs, sprintf('200-product import took %.0f ms.', $runMs));
        $this->assertLessThan(30000, $previewMs, sprintf('200-product preview took %.0f ms.', $previewMs));
    }
}
