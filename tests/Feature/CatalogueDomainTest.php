<?php

namespace Tests\Feature;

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
use App\Models\Redirect;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\CatalogueMedia;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CatalogueDomainTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_attributes_are_seeded(): void
    {
        $this->assertDatabaseHas('attributes', ['slug' => 'brand', 'type' => 'text', 'is_filterable' => true]);
        $this->assertDatabaseHas('attributes', ['slug' => 'flavour', 'type' => 'text', 'is_filterable' => true]);
    }

    public function test_category_hierarchy_builds_nested_paths_and_scopes_active_roots(): void
    {
        $devices = Category::factory()->create(['name' => 'Devices', 'slug' => 'devices', 'position' => 2]);
        $pods = Category::factory()->childOf($devices)->create(['name' => 'Pods', 'slug' => 'pods', 'position' => 1]);
        $hidden = Category::factory()->inactive()->create(['name' => 'Hidden', 'slug' => 'hidden']);

        $this->assertTrue($devices->isRoot());
        $this->assertFalse($pods->isRoot());
        $this->assertSame(['devices', 'pods'], $pods->pathSlugs());
        $this->assertSame('/shop/devices/pods', $pods->urlPath());
        $this->assertSame('/shop/devices', $devices->urlPath());

        $this->assertSame([$devices->id], Category::query()->roots()->active()->pluck('id')->all());
        $this->assertSame([$pods->id], $devices->children()->pluck('id')->all());
        $this->assertTrue($hidden->parent === null);

        $products = Product::factory()->count(2)->create(['category_id' => $pods->id]);
        $this->assertSame(2, $pods->products()->count());
        $this->assertSame($products->pluck('id')->sort()->values()->all(), $pods->products()->pluck('id')->sort()->values()->all());
    }

    public function test_product_factory_creates_a_single_default_variant_and_fallback_works(): void
    {
        $product = Product::factory()->create();

        $this->assertCount(1, $product->variants()->get());
        $default = $product->defaultVariant();
        $this->assertNotNull($default);
        $this->assertSame('', $default->option_signature);
        $this->assertTrue($default->inStock());
        $this->assertSame(10, $default->stock);

        $fallback = Product::factory()->withoutDefaultVariant()->create();
        $this->assertCount(0, $fallback->variants()->get());
        $this->assertNull($fallback->defaultVariant());

        $inactive = ProductVariant::factory()->for($fallback)->inactive()->create(['price' => 3200]);
        $fallback->load('variants');

        $this->assertSame($inactive->id, $fallback->defaultVariant()?->id);
        $this->assertFalse($inactive->inStock());
    }

    public function test_variant_option_groups_are_unique_per_variant_and_signatures_unique_per_product(): void
    {
        $product = Product::factory()->withoutDefaultVariant()->create();
        $group = ProductOptionGroup::factory()->for($product)->create(['name' => 'Strength', 'position' => 0]);
        $low = ProductOptionValue::factory()->for($group, 'group')->create(['value' => '10mg', 'position' => 0]);
        $high = ProductOptionValue::factory()->for($group, 'group')->create(['value' => '20mg', 'position' => 1]);

        $variant = ProductVariant::factory()->for($product)->create(['option_signature' => '10mg']);
        $variant->optionValues()->attach($low->id, ['product_option_group_id' => $group->id]);

        $this->assertSame(['10mg'], $variant->optionValues()->pluck('value')->all());
        $this->assertSame($group->id, $low->group->id);

        try {
            DB::transaction(fn () => $variant->optionValues()->attach($high->id, ['product_option_group_id' => $group->id]));
            $this->fail('Attaching two options from the same group should violate the unique constraint.');
        } catch (QueryException $exception) {
            $this->assertSame('23505', (string) $exception->errorInfo[0]);
        }

        $this->assertSame(1, $variant->optionValues()->count());

        try {
            DB::transaction(fn () => ProductVariant::factory()->for($product)->create(['option_signature' => '10mg']));
            $this->fail('Duplicate option signatures within a product should be rejected.');
        } catch (QueryException $exception) {
            $this->assertSame('23505', (string) $exception->errorInfo[0]);
        }

        $otherProduct = Product::factory()->withoutDefaultVariant()->create();
        $otherVariant = ProductVariant::factory()->for($otherProduct)->create(['option_signature' => '10mg']);
        $this->assertSame('10mg', $otherVariant->option_signature);
    }

    public function test_typed_attribute_values_can_be_stored_and_read(): void
    {
        $brand = Attribute::query()->where('slug', 'brand')->firstOrFail();
        $nicotine = Attribute::factory()->number('mg')->create(['name' => 'Nicotine', 'slug' => 'nicotine']);
        $sealed = Attribute::factory()->boolean()->create(['name' => 'Sealed', 'slug' => 'sealed']);
        $product = Product::factory()->create();

        ProductAttributeValue::create(['product_id' => $product->id, 'attribute_id' => $brand->id, 'value' => 'Vape Circuit']);
        ProductAttributeValue::create(['product_id' => $product->id, 'attribute_id' => $nicotine->id, 'numeric_value' => 20]);
        ProductAttributeValue::create(['product_id' => $product->id, 'attribute_id' => $sealed->id, 'boolean_value' => false]);

        $product->load('attributeValues.attribute');

        $this->assertSame('Vape Circuit', $product->attributeValue('brand'));
        $this->assertSame('20', $product->attributeValue('nicotine'));
        $this->assertSame('No', $product->attributeValue('sealed'));
        $this->assertNull($product->attributeValue('missing'));

        $this->assertDatabaseHas('product_attribute_values', [
            'product_id' => $product->id,
            'attribute_id' => $brand->id,
            'value' => 'Vape Circuit',
        ]);
    }

    public function test_product_slug_changes_create_and_collapse_301_redirects(): void
    {
        $product = Product::factory()->create(['slug' => 'first-pod']);

        $this->assertDatabaseCount('redirects', 0);

        $product->update(['slug' => 'second-pod']);
        $redirect = Redirect::query()->where('old_path', '/products/first-pod')->first();
        $this->assertNotNull($redirect);
        $this->assertSame('/products/second-pod', $redirect->new_path);
        $this->assertSame(301, $redirect->status_code);

        $product->update(['slug' => 'third-pod']);
        $this->assertSame('/products/third-pod', Redirect::query()->where('old_path', '/products/first-pod')->value('new_path'));
        $this->assertSame('/products/third-pod', Redirect::query()->where('old_path', '/products/second-pod')->value('new_path'));
        $this->assertDatabaseCount('redirects', 2);

        $product->update(['name' => 'Renamed without slug change']);
        $this->assertDatabaseCount('redirects', 2);

        $product->update(['slug' => 'first-pod']);
        $this->assertDatabaseMissing('redirects', ['old_path' => '/products/first-pod']);
        $this->assertSame('/products/first-pod', Redirect::query()->where('old_path', '/products/third-pod')->value('new_path'));
    }

    public function test_full_text_search_vector_tracks_name_description_and_variant_skus(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL full-text search is required.');
        }

        $product = Product::factory()->withoutDefaultVariant()->create([
            'name' => 'Nebula Pod Kit',
            'slug' => 'nebula-pod-kit',
            'short_description' => 'Smooth ceramic pod system',
            'description' => '<p>Long lasting battery for daily use</p>',
        ]);
        ProductVariant::factory()->for($product)->create(['sku' => 'VCX9001']);

        $prefixCount = fn (string $prefix) => DB::table('products')
            ->whereRaw("search_vector @@ to_tsquery('simple', ?)", [$prefix.':*'])
            ->count();

        $this->assertSame(1, $prefixCount('nebu'));
        $this->assertSame(1, $prefixCount('cera'));
        $this->assertSame(1, $prefixCount('batte'));
        $this->assertSame(1, $prefixCount('vcx9'));
        $this->assertSame(0, $prefixCount('zzzz'));

        $product->update(['name' => 'Orbit Mod']);
        $this->assertSame(0, $prefixCount('nebu'));
        $this->assertSame(1, $prefixCount('orbit'));

        $product->variants()->first()->update(['sku' => 'ZZTOP42']);
        $this->assertSame(0, $prefixCount('vcx9'));
        $this->assertSame(1, $prefixCount('zztop'));
    }

    public function test_stock_movements_record_delta_result_and_actor(): void
    {
        $user = User::factory()->create();
        $variant = ProductVariant::factory()->create(['stock' => 10]);

        $variant->update(['stock' => 16]);
        $movement = StockMovement::record($variant, 6, 'manual', $user->id, 'Restock from supplier');
        $variant->update(['stock' => 14]);
        StockMovement::record($variant, -2, 'correction', null, 'Damaged units');

        $this->assertSame(6, $movement->quantity);
        $this->assertSame(16, $movement->stock_after);
        $this->assertSame('manual', $movement->reason);
        $this->assertSame($user->id, $movement->user->id);
        $this->assertSame($variant->id, $movement->variant->id);
        $this->assertCount(2, $variant->stockMovements()->get());
        $this->assertSame(-2, $variant->stockMovements()->first()->quantity);
    }

    public function test_product_image_payload_exposes_derivative_variants_and_paths(): void
    {
        $image = ProductImage::factory()->primary()->create([
            'path' => 'catalogue/products/1/abc',
            'original_path' => 'catalogue/products/1/abc-original.png',
            'alt_text' => 'Nebula pod device front view',
        ]);

        $payload = $image->payload();

        $this->assertSame('Nebula pod device front view', $payload['alt']);
        $this->assertSame(1200, $payload['width']);
        $this->assertTrue($payload['is_primary']);
        $this->assertSame('/media/catalogue/products/1/abc-960.jpg', $payload['jpeg']);
        $this->assertSame('/media/catalogue/products/1/abc-960.webp', $payload['webp']);
        $this->assertStringContainsString('/media/catalogue/products/1/abc-480.jpg 480w', $payload['jpeg_srcset']);
        $this->assertStringContainsString('/media/catalogue/products/1/abc-960.webp 960w', $payload['webp_srcset']);

        $paths = $image->derivativePaths();
        $this->assertContains('catalogue/products/1/abc-original.png', $paths);
        $this->assertContains('catalogue/products/1/abc-480.jpg', $paths);
        $this->assertContains('catalogue/products/1/abc-480.webp', $paths);
        $this->assertContains('catalogue/products/1/abc-960.jpg', $paths);
        $this->assertContains('catalogue/products/1/abc-960.webp', $paths);
        $this->assertSame('/media/catalogue/products/1/abc-960.jpg', CatalogueMedia::url('catalogue/products/1/abc-960.jpg'));
    }

    public function test_product_scopes_and_import_history_relations(): void
    {
        Product::factory()->create(['status' => Product::STATUS_PUBLISHED, 'is_featured' => true]);
        Product::factory()->draft()->featured()->create();
        Product::factory()->create(['status' => Product::STATUS_PUBLISHED, 'is_featured' => false]);

        $this->assertSame(2, Product::query()->published()->count());
        $this->assertSame(1, Product::query()->published()->featured()->count());

        $import = ProductImport::factory()->create();
        ProductImportError::create([
            'product_import_id' => $import->id,
            'row_number' => 4,
            'column_name' => 'variant_price',
            'message' => 'Price must be numeric.',
        ]);
        ProductImportError::create([
            'product_import_id' => $import->id,
            'row_number' => 2,
            'column_name' => 'variant_sku',
            'message' => 'SKU is required.',
            'severity' => 'warning',
        ]);

        $this->assertTrue($import->isRunnable());
        $this->assertSame([2, 4], $import->errors()->pluck('row_number')->all());
        $this->assertSame($import->id, $import->errors()->first()->import->id);
    }
}
