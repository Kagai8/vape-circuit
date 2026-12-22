<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\ProductOptionGroup;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StorefrontCatalogueTest extends TestCase
{
    use RefreshDatabase;

    private function category(string $name, ?Category $parent = null, array $overrides = []): Category
    {
        return Category::factory()->create([
            'name' => $name,
            'slug' => str($name)->slug()->toString(),
            'parent_id' => $parent?->id,
            ...$overrides,
        ]);
    }

    private function attribute(string $slug): Attribute
    {
        return Attribute::query()->where('slug', $slug)->firstOrFail();
    }

    private function setAttribute(Product $product, string $slug, mixed $value): void
    {
        $attribute = $this->attribute($slug);

        $payload = ['product_id' => $product->id, 'attribute_id' => $attribute->id];

        if ($attribute->type === Attribute::TYPE_BOOLEAN) {
            $payload['boolean_value'] = (bool) $value;
        } elseif ($attribute->type === Attribute::TYPE_NUMBER) {
            $payload['numeric_value'] = (float) $value;
        } else {
            $payload['value'] = (string) $value;
        }

        ProductAttributeValue::create($payload);
    }

    /**
     * @param  array<int, array{price: float, stock: int, active?: bool, sku?: string}>  $variants
     */
    private function productWithVariants(Category $category, string $name, array $variants, array $overrides = []): Product
    {
        $product = Product::factory()->withoutDefaultVariant()->create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => str($name)->slug()->toString(),
            ...$overrides,
        ]);

        foreach ($variants as $index => $variant) {
            ProductVariant::factory()->create([
                'product_id' => $product->id,
                'name' => 'Variant '.($index + 1),
                'sku' => $variant['sku'] ?? strtoupper(str($name)->slug()->replace('-', '')->limit(14, '').'').'-'.($index + 1),
                'price' => $variant['price'],
                'stock' => $variant['stock'],
                'is_active' => $variant['active'] ?? true,
                'position' => $index,
            ]);
        }

        return $product;
    }

    public function test_shop_lists_only_visible_products_with_price_ranges_and_category_pages(): void
    {
        $devices = $this->category('Devices');
        $pods = $this->category('Pod Kits', $devices);
        $liquids = $this->category('E-Liquids');
        $hidden = $this->category('Hidden Corner', null, ['slug' => 'hidden-corner', 'is_active' => false]);

        $core = $this->productWithVariants($pods, 'Nebula Core Pod Kit', [
            ['price' => 2000, 'stock' => 4, 'sku' => 'CORE-1'],
            ['price' => 3500, 'stock' => 2, 'sku' => 'CORE-2'],
        ], ['is_featured' => true]);
        $this->setAttribute($core, 'brand', 'Nebula');
        $this->setAttribute($core, 'flavour', 'Mango');

        $single = $this->productWithVariants($liquids, 'Frost Mango 30ml', [
            ['price' => 1200, 'stock' => 9, 'sku' => 'FROST-1'],
        ]);

        $draft = $this->productWithVariants($pods, 'Draft Device', [
            ['price' => 2500, 'stock' => 3],
        ], ['status' => Product::STATUS_DRAFT]);

        $hiddenProduct = $this->productWithVariants($hidden, 'Hidden Product', [
            ['price' => 2500, 'stock' => 3],
        ]);

        $noActiveVariants = $this->productWithVariants($pods, 'Retired Device', [
            ['price' => 2500, 'stock' => 3, 'active' => false],
        ]);

        $this->get('/shop')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Shop')
                ->where('base_url', '/shop')
                ->where('active_category', null)
                ->where('has_active_filters', false)
                ->has('products.data', 2)
                ->where('products.total', 2)
                ->where('filters.sort', 'newest')
                ->has('sort_options', 5)
                ->has('facets.categories', 2)
                ->where('facets.brands', ['Nebula'])
                ->where('facets.flavours', ['Mango'])
                ->where('facets.price.min', 1200)
                ->where('facets.price.max', 3500));

        $this->get('/shop')
            ->assertInertia(function (Assert $page) use ($core, $single, $draft, $hiddenProduct, $noActiveVariants): void {
                $page->has('products.data', 2);

                $cards = collect($page->toArray()['props']['products']['data'])->keyBy('slug');
                $this->assertFalse($cards->has($draft->slug));
                $this->assertFalse($cards->has($hiddenProduct->slug));
                $this->assertFalse($cards->has($noActiveVariants->slug));

                $card = $cards->get($core->slug);
                $this->assertSame('From KES 2,000', $card['price']['label']);
                $this->assertTrue($card['price']['is_range']);
                $this->assertEquals(2000, $card['price']['min']);
                $this->assertEquals(3500, $card['price']['max']);
                $this->assertSame(2, $card['variant_count']);
                $this->assertSame('in_stock', $card['stock_state']);
                $this->assertTrue($card['in_stock']);
                $this->assertSame('Nebula', $card['brand']);
                $this->assertSame('Mango', $card['flavour']);
                $this->assertSame('Pod Kits', $card['category']['name']);
                $this->assertSame('/shop/devices/pod-kits', $card['category']['url']);

                $flat = $cards->get($single->slug);
                $this->assertSame('KES 1,200', $flat['price']['label']);
                $this->assertFalse($flat['price']['is_range']);
            });

        $this->get('/shop/devices')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Shop')
                ->where('base_url', '/shop/devices')
                ->where('active_category.slug', 'devices')
                ->where('active_category.children.0.url', '/shop/devices/pod-kits')
                ->has('products.data', 1)
                ->where('products.data.0.slug', 'nebula-core-pod-kit')
                ->where('breadcrumbs.2.label', 'Devices'));

        $this->get('/shop/devices/pod-kits')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Shop')
                ->where('base_url', '/shop/devices/pod-kits')
                ->where('active_category.slug', 'pod-kits')
                ->where('active_category.parent.url', '/shop/devices')
                ->has('products.data', 1)
                ->where('breadcrumbs', [
                    ['label' => 'Home', 'url' => '/'],
                    ['label' => 'Shop', 'url' => '/shop'],
                    ['label' => 'Devices', 'url' => '/shop/devices'],
                    ['label' => 'Pod Kits', 'url' => '/shop/devices/pod-kits'],
                ]));

        $this->get('/shop/pod-kits')
            ->assertRedirect('/shop/devices/pod-kits')
            ->assertStatus(301);

        $this->get('/shop/hidden-corner')->assertNotFound();
        $this->get('/shop/devices/unknown')->assertNotFound();
        $this->get('/shop/unknown')->assertNotFound();

        $inactiveChild = $this->category('Archived', $devices, ['slug' => 'archived', 'is_active' => false]);
        $this->get("/shop/devices/{$inactiveChild->slug}")->assertNotFound();
    }

    public function test_product_slug_changes_redirect_old_paths_permanently(): void
    {
        $category = $this->category('Devices');
        $product = $this->productWithVariants($category, 'Nebula Core Pod Kit', [
            ['price' => 2500, 'stock' => 4],
        ]);

        $product->update(['slug' => 'nebula-core-v2']);

        $this->assertDatabaseHas('redirects', [
            'old_path' => '/products/nebula-core-pod-kit',
            'new_path' => '/products/nebula-core-v2',
            'status_code' => 301,
        ]);

        $this->get('/products/nebula-core-pod-kit')
            ->assertRedirect('/products/nebula-core-v2')
            ->assertStatus(301);

        $product->update(['slug' => 'nebula-core-v3']);

        $this->get('/products/nebula-core-pod-kit')
            ->assertRedirect('/products/nebula-core-v3')
            ->assertStatus(301);
        $this->get('/products/nebula-core-v2')
            ->assertRedirect('/products/nebula-core-v3')
            ->assertStatus(301);

        $this->get('/products/never-existed')->assertNotFound();
    }

    public function test_search_matches_name_description_and_sku_with_prefix_matching(): void
    {
        $category = $this->category('Devices');

        $core = $this->productWithVariants($category, 'Solstice Ceramic Pod Kit', [
            ['price' => 2500, 'stock' => 4, 'sku' => 'SLS-KIT-001'],
        ], ['description' => 'A pocket-friendly device with a smooth ceramic coil.', 'short_description' => 'Pocket-friendly device for daily use.']);

        $mango = $this->productWithVariants($category, 'Mango Ice E-Liquid', [
            ['price' => 1200, 'stock' => 7, 'sku' => 'LIQ-MANGO-30'],
        ], ['description' => 'Chilled tropical mango blend.', 'short_description' => 'Chilled fruit blend for all-day vaping.']);

        $this->productWithVariants($category, 'Unrelated Charger', [
            ['price' => 900, 'stock' => 2, 'sku' => 'CHG-USB-01'],
        ], ['description' => 'A simple charging cable.', 'short_description' => 'Charging cable for desk or travel.']);

        $search = function (string $q): array {
            $response = $this->get('/shop?q='.urlencode($q));
            $response->assertOk();

            return $response->viewData('page')['props']['products']['data'];
        };

        $this->assertSame(['solstice-ceramic-pod-kit'], array_column($search('ceramic'), 'slug'));
        $this->assertSame(['solstice-ceramic-pod-kit'], array_column($search('sol'), 'slug'));
        $this->assertSame(['solstice-ceramic-pod-kit'], array_column($search('SLS-KIT'), 'slug'));
        $this->assertSame(['mango-ice-e-liquid'], array_column($search('liq-mango'), 'slug'));
        $this->assertSame(['mango-ice-e-liquid'], array_column($search('tropical'), 'slug'));
        $this->assertSame([], $search('zzzz-not-found'));

        $this->get('/shop?q=pod')
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.q', 'pod')
                ->where('filters.sort', 'relevance')
                ->where('has_active_filters', true)
                ->where('seo.title', 'Search results for “pod”')
                ->where('seo.noindex', true));
    }

    public function test_url_driven_filters_cover_brand_flavour_category_price_stock_and_typed_attributes(): void
    {
        $devices = $this->category('Devices');
        $pods = $this->category('Pods', $devices);
        $liquids = $this->category('Liquids');

        $nicotine = Attribute::factory()->number('mg')->create(['name' => 'Nicotine', 'slug' => 'nicotine', 'position' => 3]);
        $sealed = Attribute::factory()->boolean()->create(['name' => 'Sealed', 'slug' => 'sealed', 'position' => 4]);
        $coil = Attribute::factory()->create(['name' => 'Coil', 'slug' => 'coil', 'position' => 5]);

        $p1 = $this->productWithVariants($pods, 'P1 Nebula Mango Pod', [['price' => 2500, 'stock' => 5]]);
        $this->setAttribute($p1, 'brand', 'Nebula');
        $this->setAttribute($p1, 'flavour', 'Mango');
        $this->setAttribute($p1, 'nicotine', 20);
        $this->setAttribute($p1, 'sealed', true);
        $this->setAttribute($p1, 'coil', 'Mesh');

        $p2 = $this->productWithVariants($liquids, 'P2 Frost Mint Liquid', [['price' => 1200, 'stock' => 0]]);
        $this->setAttribute($p2, 'brand', 'Frost');
        $this->setAttribute($p2, 'flavour', 'Mint');
        $this->setAttribute($p2, 'nicotine', 10);
        $this->setAttribute($p2, 'sealed', false);
        $this->setAttribute($p2, 'coil', 'Ceramic');

        $p3 = $this->productWithVariants($devices, 'P3 Nebula Mint Kit', [['price' => 4500, 'stock' => 2]]);
        $this->setAttribute($p3, 'brand', 'Nebula');
        $this->setAttribute($p3, 'flavour', 'Mint');
        $this->setAttribute($p3, 'nicotine', 35);
        $this->setAttribute($p3, 'sealed', true);
        $this->setAttribute($p3, 'coil', 'Mesh');

        $p4 = $this->productWithVariants($liquids, 'P4 Frost Mango Liquid', [['price' => 1500, 'stock' => 8]]);
        $this->setAttribute($p4, 'brand', 'Frost');
        $this->setAttribute($p4, 'flavour', 'Mango');
        $this->setAttribute($p4, 'nicotine', 20);
        $this->setAttribute($p4, 'sealed', false);
        $this->setAttribute($p4, 'coil', 'Mesh');

        $slugs = function (string $query): array {
            $response = $this->get('/shop?'.$query);
            $response->assertOk();

            $props = $response->viewData('page')['props'];
            $list = array_column($props['products']['data'], 'slug');
            sort($list);

            return $list;
        };

        $this->assertSame(['p1-nebula-mango-pod', 'p3-nebula-mint-kit'], $slugs('brand[]=nebula'));
        $this->assertSame(['p1-nebula-mango-pod', 'p2-frost-mint-liquid', 'p3-nebula-mint-kit', 'p4-frost-mango-liquid'], $slugs('brand[]=Nebula&brand[]=Frost'));
        $this->assertSame(['p1-nebula-mango-pod'], $slugs('brand[]=Nebula&flavour[]=Mango'));
        $this->assertSame(['p1-nebula-mango-pod'], $slugs('flavour[]=MANGO&brand[]=Nebula'));
        $this->assertSame(['p1-nebula-mango-pod', 'p3-nebula-mint-kit'], $slugs('category[]=devices'));
        $this->assertSame(['p1-nebula-mango-pod'], $slugs('category[]=pods'));
        $this->assertSame(['p2-frost-mint-liquid', 'p4-frost-mango-liquid'], $slugs('category[]=liquids'));
        $this->assertSame(['p1-nebula-mango-pod', 'p3-nebula-mint-kit'], $slugs('min_price=2000'));
        $this->assertSame(['p2-frost-mint-liquid', 'p4-frost-mango-liquid'], $slugs('max_price=2000'));
        $this->assertSame(['p1-nebula-mango-pod', 'p3-nebula-mint-kit'], $slugs('min_price=5000&max_price=2000'));
        $this->assertSame(['p1-nebula-mango-pod', 'p3-nebula-mint-kit', 'p4-frost-mango-liquid'], $slugs('stock=in_stock'));
        $this->assertSame(['p2-frost-mint-liquid'], $slugs('stock=out_of_stock'));
        $this->assertSame(['p1-nebula-mango-pod', 'p4-frost-mango-liquid'], $slugs('attrs[nicotine][min]=15&attrs[nicotine][max]=25'));
        $this->assertSame(['p1-nebula-mango-pod', 'p3-nebula-mint-kit'], $slugs('attrs[sealed][]=1'));
        $this->assertSame(['p2-frost-mint-liquid', 'p4-frost-mango-liquid'], $slugs('attrs[sealed][]=0'));
        $this->assertSame(['p2-frost-mint-liquid'], $slugs('attrs[coil][]=Ceramic'));
        $this->assertSame(
            ['p1-nebula-mango-pod', 'p2-frost-mint-liquid', 'p3-nebula-mint-kit', 'p4-frost-mango-liquid'],
            $slugs('stock=invalid&sort=invalid'),
        );

        $this->get('/shop?min_price=5000&max_price=2000&stock=in_stock&sort=invalid')
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.min_price', 2000)
                ->where('filters.max_price', 5000)
                ->where('filters.stock', 'in_stock')
                ->where('filters.sort', 'newest')
                ->where('has_active_filters', true));

        // Category page scope intersects with query filters.
        $this->get('/shop/devices/pods?brand[]=Frost')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('products.data', 0)
                ->where('filters.brand', ['Frost'])
                ->where('has_active_filters', true)
                ->where('seo.noindex', true));

        $this->get('/shop')
            ->assertInertia(function (Assert $page) use ($nicotine, $sealed, $coil): void {
                $props = $page->toArray()['props'];
                $facets = $props['facets'];

                $this->assertEqualsCanonicalizing(['Frost', 'Nebula'], $facets['brands']);
                $this->assertEqualsCanonicalizing(['Mango', 'Mint'], $facets['flavours']);
                $this->assertEquals(1200, $facets['price']['min']);
                $this->assertEquals(4500, $facets['price']['max']);

                $typed = collect($facets['attributes'])->keyBy('slug');
                $this->assertSame($nicotine->id, $this->attribute('nicotine')->id);
                $this->assertSame('number', $typed['nicotine']['type']);
                $this->assertSame('mg', $typed['nicotine']['unit']);
                $this->assertEquals(10, $typed['nicotine']['min']);
                $this->assertEquals(35, $typed['nicotine']['max']);
                $this->assertSame('boolean', $typed['sealed']['type']);
                $this->assertSame([['value' => '1', 'label' => 'Yes'], ['value' => '0', 'label' => 'No']], $typed['sealed']['options']);
                $this->assertSame('text', $typed['coil']['type']);
                $this->assertEqualsCanonicalizing(['Mesh', 'Ceramic'], array_column($typed['coil']['options'], 'value'));
                $this->assertSame($sealed->id, $this->attribute('sealed')->id);
                $this->assertSame($coil->id, $this->attribute('coil')->id);
            });
    }

    public function test_sorting_and_filter_preserving_pagination(): void
    {
        $category = $this->category('Devices');

        for ($i = 1; $i <= 14; $i++) {
            $number = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $product = $this->productWithVariants($category, "Gadget {$number}", [
                ['price' => 1000 + $i * 100, 'stock' => 4, 'sku' => "GADGET-{$number}"],
            ], [
                'slug' => "gadget-{$number}",
                'created_at' => now()->subMinutes(60 - $i),
            ]);
            $this->setAttribute($product, 'brand', 'Nebula');
        }

        $order = function (string $sort): array {
            $response = $this->get('/shop?sort='.$sort);
            $response->assertOk();

            return array_column($response->viewData('page')['props']['products']['data'], 'slug');
        };

        $this->assertSame('gadget-14', $order('newest')[0]);
        $this->assertSame('gadget-01', $order('price_asc')[0]);
        $this->assertSame('gadget-14', $order('price_desc')[0]);
        $this->assertSame('gadget-01', $order('name')[0]);

        $this->get('/shop')
            ->assertInertia(fn (Assert $page) => $page
                ->where('products.current_page', 1)
                ->where('products.last_page', 2)
                ->has('products.data', 12)
                ->where('products.data.0.slug', 'gadget-14'));

        $this->get('/shop?sort=name&brand[]=Nebula&page=2')
            ->assertOk()
            ->assertInertia(function (Assert $page): void {
                $props = $page->toArray()['props'];
                $products = $props['products'];

                $this->assertSame(2, $products['current_page']);
                $this->assertSame(2, $products['last_page']);
                $this->assertSame(14, $products['total']);
                $this->assertSame(['gadget-13', 'gadget-14'], array_column($products['data'], 'slug'));
                $this->assertSame(['Nebula'], $props['filters']['brand']);
                $this->assertSame('name', $props['filters']['sort']);
                $this->assertStringContainsString('sort=name', $products['first_page_url']);
                $this->assertStringContainsString('brand%5B0%5D=Nebula', $products['first_page_url']);
                $this->assertStringContainsString('page=1', $products['first_page_url']);
            });

        $this->get('/shop?q=gadget&sort=relevance')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('products.total', 14)
                ->where('filters.sort', 'relevance'));
    }

    public function test_product_page_shows_variant_selector_details_and_out_of_stock_states(): void
    {
        $devices = $this->category('Devices');
        $pods = $this->category('Pod Kits', $devices);

        $product = Product::factory()->withoutDefaultVariant()->create([
            'category_id' => $pods->id,
            'name' => 'Nebula Core Pod Kit',
            'slug' => 'nebula-core-pod-kit',
            'short_description' => 'Compact pod kit.',
            'description' => 'The full description.',
            'meta_title' => null,
        ]);
        $this->setAttribute($product, 'brand', 'Nebula');
        Attribute::factory()->number('mg')->create(['name' => 'Nicotine', 'slug' => 'nicotine', 'position' => 3]);
        Attribute::factory()->boolean()->create(['name' => 'Sealed', 'slug' => 'sealed', 'position' => 4]);
        $this->setAttribute($product, 'nicotine', 20);
        $this->setAttribute($product, 'sealed', true);

        $size = ProductOptionGroup::factory()->create(['product_id' => $product->id, 'name' => 'Size', 'position' => 0]);
        $colour = ProductOptionGroup::factory()->create(['product_id' => $product->id, 'name' => 'Colour', 'position' => 1]);
        $small = ProductOptionValue::factory()->create(['product_option_group_id' => $size->id, 'value' => 'Small', 'position' => 0]);
        $large = ProductOptionValue::factory()->create(['product_option_group_id' => $size->id, 'value' => 'Large', 'position' => 1]);
        $blue = ProductOptionValue::factory()->create(['product_option_group_id' => $colour->id, 'value' => 'Blue', 'position' => 0]);
        $red = ProductOptionValue::factory()->create(['product_option_group_id' => $colour->id, 'value' => 'Red', 'position' => 1]);

        $smallBlue = ProductVariant::factory()->create([
            'product_id' => $product->id,
            'name' => 'Small / Blue',
            'sku' => 'CORE-SM-BL',
            'price' => 2500,
            'compare_at_price' => 3000,
            'stock' => 0,
            'is_active' => true,
            'position' => 0,
        ]);
        $smallBlue->optionValues()->attach([
            $small->id => ['product_option_group_id' => $size->id],
            $blue->id => ['product_option_group_id' => $colour->id],
        ]);

        $largeBlue = ProductVariant::factory()->create([
            'product_id' => $product->id,
            'name' => 'Large / Blue',
            'sku' => 'CORE-LG-BL',
            'price' => 2800,
            'compare_at_price' => null,
            'stock' => 4,
            'is_active' => true,
            'position' => 1,
        ]);
        $largeBlue->optionValues()->attach([
            $large->id => ['product_option_group_id' => $size->id],
            $blue->id => ['product_option_group_id' => $colour->id],
        ]);

        $inactive = ProductVariant::factory()->create([
            'product_id' => $product->id,
            'name' => 'Large / Red',
            'sku' => 'CORE-LG-RD',
            'price' => 2900,
            'stock' => 10,
            'is_active' => false,
            'position' => 2,
        ]);
        $inactive->optionValues()->attach([
            $large->id => ['product_option_group_id' => $size->id],
            $red->id => ['product_option_group_id' => $colour->id],
        ]);

        $this->get('/products/nebula-core-pod-kit')
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($smallBlue, $largeBlue, $size, $colour, $small, $large, $blue, $red): void {
                $page->component('Product');

                $props = $page->toArray()['props'];
                $data = $props['product'];

                $this->assertSame('Nebula Core Pod Kit', $data['name']);
                $this->assertSame('/products/nebula-core-pod-kit', $data['url']);
                $this->assertTrue($data['in_stock']);
                $this->assertSame($largeBlue->id, $data['default_variant_id']);
                $this->assertCount(2, $data['variants']);
                $this->assertSame(['CORE-SM-BL', 'CORE-LG-BL'], array_column($data['variants'], 'sku'));

                $byId = collect($data['variants'])->keyBy('id');
                $smallRow = $byId[$smallBlue->id];
                $this->assertFalse($smallRow['in_stock']);
                $this->assertSame(0, $smallRow['stock']);
                $this->assertEquals(2500, $smallRow['price']);
                $this->assertSame('KES 2,500', $smallRow['price_label']);
                $this->assertSame('KES 3,000', $smallRow['compare_at_label']);
                $this->assertSame([
                    (string) $size->id => $small->id,
                    (string) $colour->id => $blue->id,
                ], $smallRow['options']);

                $largeRow = $byId[$largeBlue->id];
                $this->assertTrue($largeRow['in_stock']);
                $this->assertSame(4, $largeRow['stock']);
                $this->assertSame('KES 2,800', $largeRow['price_label']);
                $this->assertNull($largeRow['compare_at_label']);

                $this->assertEquals(2500, $data['price_range']['min']);
                $this->assertEquals(2800, $data['price_range']['max']);
                $this->assertTrue($data['price_range']['is_range']);
                $this->assertSame('From KES 2,500', $data['price_range']['label']);

                $this->assertSame([
                    ['id' => $size->id, 'name' => 'Size', 'values' => [['id' => $small->id, 'value' => 'Small'], ['id' => $large->id, 'value' => 'Large']]],
                    ['id' => $colour->id, 'name' => 'Colour', 'values' => [['id' => $blue->id, 'value' => 'Blue'], ['id' => $red->id, 'value' => 'Red']]],
                ], $data['option_groups']);

                $attributes = collect($data['attributes'])->keyBy('slug');
                $this->assertSame('Yes', $attributes['sealed']['value']);
                $this->assertSame('Nicotine (mg)', $attributes['nicotine']['name']);
                $this->assertSame('20', $attributes['nicotine']['value']);
                $this->assertSame('Nebula', $attributes['brand']['value']);

                $this->assertSame(['Home', 'Shop', 'Devices', 'Pod Kits', 'Nebula Core Pod Kit'], array_column($data['breadcrumbs'], 'label'));
                $this->assertSame('/shop/devices/pod-kits', $data['breadcrumbs'][3]['url']);
                $this->assertSame('/products/nebula-core-pod-kit', $data['breadcrumbs'][4]['url']);
            });

        $soldOut = $this->productWithVariants($pods, 'Sold Out Device', [
            ['price' => 3100, 'stock' => 0, 'sku' => 'SOLDOUT-1'],
            ['price' => 3100, 'stock' => 0, 'sku' => 'SOLDOUT-2'],
        ]);

        $this->get("/products/{$soldOut->slug}")
            ->assertOk()
            ->assertInertia(function (Assert $page): void {
                $data = $page->toArray()['props']['product'];

                $this->assertFalse($data['in_stock']);
                $this->assertCount(2, $data['variants']);
                $this->assertFalse($data['variants'][0]['in_stock']);
                $this->assertFalse($data['variants'][1]['in_stock']);
                $this->assertSame('KES 3,100', $data['price_range']['label']);
                $this->assertFalse($data['price_range']['is_range']);
                $this->assertNotNull($data['default_variant_id']);
            });

        $draft = $this->productWithVariants($pods, 'Draft Device', [
            ['price' => 2500, 'stock' => 4],
        ], ['status' => Product::STATUS_DRAFT]);

        $this->get("/products/{$draft->slug}")->assertNotFound();
        $this->get('/products/does-not-exist')->assertNotFound();
    }

    public function test_shop_and_product_queries_do_not_grow_with_the_number_of_products(): void
    {
        $category = $this->category('Devices');

        $seed = function (int $count) use ($category): void {
            for ($i = 0; $i < $count; $i++) {
                $product = Product::factory()->create([
                    'category_id' => $category->id,
                    'name' => 'Product '.fake()->unique()->numberBetween(1, 999999),
                ]);
                $this->setAttribute($product, 'brand', 'Nebula');
                $this->setAttribute($product, 'flavour', 'Mango');
            }
        };

        $countQueries = function (callable $callback): int {
            $queries = [];
            DB::listen(function ($query) use (&$queries): void {
                $queries[] = $query->sql;
            });

            $callback();

            return count($queries);
        };

        $seed(3);

        $small = $countQueries(fn () => $this->get('/shop')->assertOk());
        $this->get('/shop')
            ->assertInertia(fn (Assert $page) => $page->has('products.data', 3));

        $seed(12);

        $large = $countQueries(fn () => $this->get('/shop')->assertOk());
        $this->get('/shop')
            ->assertInertia(fn (Assert $page) => $page->has('products.data', 12));

        $this->assertLessThanOrEqual($small + 4, $large, "Query count grew from {$small} to {$large} when product count tripled.");
        $this->assertLessThan(45, $large, "Expected a lean query count, got {$large}.");

        $product = Product::query()->with('variants')->firstOrFail();
        $productId = $product->id;
        $productSlug = $product->slug;

        $smallProduct = $countQueries(fn () => $this->get("/products/{$productSlug}")->assertOk());
        $this->assertLessThan(30, $smallProduct);
    }

    public function test_two_hundred_products_render_the_shop_page_quickly(): void
    {
        $category = $this->category('Devices');

        for ($i = 1; $i <= 200; $i++) {
            $number = str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            $product = Product::factory()->create([
                'category_id' => $category->id,
                'name' => "Bulk Product {$number}",
                'slug' => "bulk-product-{$number}",
                'short_description' => 'Batch seeded product for catalogue performance checks.',
                'created_at' => now()->subMinutes(300 - $i),
            ]);
            $this->setAttribute($product, 'brand', $i % 2 === 0 ? 'Nebula' : 'Frost');
            $this->setAttribute($product, 'flavour', $i % 3 === 0 ? 'Mango' : 'Mint');
        }

        $started = microtime(true);
        $response = $this->get('/shop');
        $elapsedMs = (microtime(true) - $started) * 1000;

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Shop')
            ->has('products.data', 12)
            ->where('products.total', 200)
            ->where('products.last_page', 17)
            ->where('facets.price.min', 2500)
            ->where('facets.price.max', 2500));

        fwrite(STDERR, sprintf("\n[shop timing] 200 products: %.0f ms\n", $elapsedMs));

        $this->assertLessThan(90000, $elapsedMs, sprintf('Shop page with 200 products took %.0f ms.', $elapsedMs));

        $started = microtime(true);
        $this->get('/shop?q=bulk&sort=price_asc&stock=in_stock')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 12)
            ->where('products.total', 200));
        $searchMs = (microtime(true) - $started) * 1000;

        fwrite(STDERR, sprintf("[shop timing] 200 products search+sort+filter: %.0f ms\n", $searchMs));

        $this->assertLessThan(90000, $searchMs, sprintf('Search on 200 products took %.0f ms.', $searchMs));
    }
}
