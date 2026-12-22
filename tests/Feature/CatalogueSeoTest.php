<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Catalogue\CatalogueSeo;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CatalogueSeoTest extends TestCase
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

    private function brand(Product $product, string $brand): void
    {
        ProductAttributeValue::create([
            'product_id' => $product->id,
            'attribute_id' => Attribute::query()->where('slug', 'brand')->value('id'),
            'value' => $brand,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function seoProps(string $uri): array
    {
        $response = $this->get($uri);
        $response->assertOk();

        return $response->viewData('page')['props']['seo'];
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function assertJsonLdShape(array $node): void
    {
        $this->assertSame('https://schema.org', $node['@context']);
        $this->assertArrayHasKey('@type', $node);
        $this->assertNotSame('', (string) json_encode($node));
    }

    public function test_product_page_exposes_meta_canonical_open_graph_and_structured_data(): void
    {
        $devices = $this->category('Devices');
        $pods = $this->category('Pod Kits', $devices);

        $product = Product::factory()->withoutDefaultVariant()->create([
            'category_id' => $pods->id,
            'name' => 'Nebula Core Pod Kit',
            'slug' => 'nebula-core-pod-kit',
            'short_description' => 'Compact refillable pod kit with USB-C charging.',
            'description' => 'Long marketing description.',
            'meta_title' => null,
            'meta_description' => null,
        ]);
        $this->brand($product, 'Nebula');

        $primary = ProductImage::factory()->primary()->create([
            'product_id' => $product->id,
            'path' => 'catalogue/products/seo/main',
            'alt_text' => 'Nebula Core front view',
            'position' => 0,
        ]);
        ProductImage::factory()->create([
            'product_id' => $product->id,
            'path' => 'catalogue/products/seo/second',
            'alt_text' => 'Nebula Core side view',
            'position' => 1,
        ]);

        ProductVariant::factory()->create([
            'product_id' => $product->id,
            'name' => '10mg',
            'sku' => 'CORE-10',
            'price' => 2500,
            'stock' => 6,
            'is_active' => true,
            'position' => 0,
        ]);
        ProductVariant::factory()->create([
            'product_id' => $product->id,
            'name' => '20mg',
            'sku' => 'CORE-20',
            'price' => 3500,
            'stock' => 0,
            'is_active' => true,
            'position' => 1,
        ]);

        $seo = $this->seoProps('/products/nebula-core-pod-kit');
        $canonical = url('/products/nebula-core-pod-kit');

        $this->assertSame('Nebula Core Pod Kit', $seo['title']);
        $this->assertSame('Compact refillable pod kit with USB-C charging.', $seo['description']);
        $this->assertSame($canonical, $seo['canonical']);
        $this->assertSame('/media/catalogue/products/seo/main-960.jpg', $seo['image']);
        $this->assertSame('Nebula Core front view', $seo['image_alt']);
        $this->assertSame('product', $seo['type']);
        $this->assertFalse($seo['noindex']);
        $this->assertCount(2, $seo['json_ld']);

        [$productLd, $breadcrumbLd] = $seo['json_ld'];
        $this->assertJsonLdShape($productLd);
        $this->assertSame('Product', $productLd['@type']);
        $this->assertSame('Nebula Core Pod Kit', $productLd['name']);
        $this->assertSame('CORE-10', $productLd['sku']);
        $this->assertSame($canonical, $productLd['url']);
        $this->assertSame('Nebula', $productLd['brand']['name']);
        $this->assertSame('Brand', $productLd['brand']['@type']);
        $this->assertSame('Pod Kits', $productLd['category']);
        $this->assertSame([
            url('/media/catalogue/products/seo/main-960.jpg'),
            url('/media/catalogue/products/seo/second-960.jpg'),
        ], $productLd['image']);
        $this->assertCount(2, $productLd['offers']);

        [$firstOffer, $secondOffer] = $productLd['offers'];
        $this->assertSame('Offer', $firstOffer['@type']);
        $this->assertSame('KES', $firstOffer['priceCurrency']);
        $this->assertSame('2500.00', $firstOffer['price']);
        $this->assertSame('https://schema.org/InStock', $firstOffer['availability']);
        $this->assertSame($canonical, $firstOffer['url']);
        $this->assertSame('CORE-10', $firstOffer['sku']);
        $this->assertSame('10mg', $firstOffer['name']);
        $this->assertSame('3500.00', $secondOffer['price']);
        $this->assertSame('https://schema.org/OutOfStock', $secondOffer['availability']);

        $this->assertJsonLdShape($breadcrumbLd);
        $this->assertSame('BreadcrumbList', $breadcrumbLd['@type']);
        $this->assertSame(['Home', 'Shop', 'Devices', 'Pod Kits', 'Nebula Core Pod Kit'], array_column($breadcrumbLd['itemListElement'], 'name'));
        $this->assertSame([1, 2, 3, 4, 5], array_column($breadcrumbLd['itemListElement'], 'position'));
        $this->assertSame(url('/products/nebula-core-pod-kit'), $breadcrumbLd['itemListElement'][4]['item']);
        $this->assertSame(url('/shop/devices/pod-kits'), $breadcrumbLd['itemListElement'][3]['item']);
        $this->assertNotNull($primary->fresh());

        // Ensure the whole JSON-LD payload encodes and decodes cleanly as valid JSON.
        $encoded = json_encode($seo['json_ld'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $decoded = json_decode($encoded, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('Product', $decoded[0]['@type']);
        $this->assertSame('BreadcrumbList', $decoded[1]['@type']);
    }

    public function test_product_meta_overrides_and_fallbacks(): void
    {
        $category = $this->category('Devices');

        $overridden = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Frost Mint 30ml',
            'slug' => 'frost-mint-30ml',
            'short_description' => 'Default description.',
            'description' => 'Long description.',
            'meta_title' => 'Buy Frost Mint 30ml in Nairobi',
            'meta_description' => 'Custom meta description for search engines.',
        ]);

        $seo = $this->seoProps('/products/frost-mint-30ml');
        $this->assertSame('Buy Frost Mint 30ml in Nairobi', $seo['title']);
        $this->assertSame('Custom meta description for search engines.', $seo['description']);
        $this->assertSame('/og-default.png', $seo['image']);
        $this->assertSame('Frost Mint 30ml', $seo['image_alt']);
        $this->assertFalse($seo['noindex']);

        [$productLd] = $seo['json_ld'];
        $this->assertSame('Vape Circuit', $productLd['brand']['name']);
        $this->assertSame([url('/og-default.png')], $productLd['image']);
        $this->assertSame('Product', $productLd['@type']);
        $this->assertCount(1, $productLd['offers']);
        $this->assertSame('2500.00', $productLd['offers'][0]['price']);
        $this->assertSame('KES', $productLd['offers'][0]['priceCurrency']);
        $this->assertSame('https://schema.org/InStock', $productLd['offers'][0]['availability']);

        $noShort = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Plain Device',
            'slug' => 'plain-device',
            'short_description' => null,
            'description' => '<p>Stripped description text for fallback.</p>',
            'meta_title' => null,
            'meta_description' => null,
        ]);

        $fallback = $this->seoProps('/products/plain-device');
        $this->assertSame('Plain Device', $fallback['title']);
        $this->assertSame('Stripped description text for fallback.', $fallback['description']);

        $draft = Product::factory()->draft()->create([
            'category_id' => $category->id,
            'name' => 'Secret Draft',
            'slug' => 'secret-draft',
            'meta_title' => null,
            'meta_description' => null,
        ]);
        $draft->load(['category.parent', 'images', 'variants', 'attributeValues.attribute']);
        $draftSeo = CatalogueSeo::product($draft, [['label' => 'Home', 'url' => '/']]);
        $this->assertTrue($draftSeo['noindex']);
        $this->assertNotNull($overridden->id);
        $this->assertNotNull($noShort->id);
    }

    public function test_category_and_shop_pages_expose_meta_open_graph_and_collection_json_ld(): void
    {
        $devices = $this->category('Devices', null, [
            'description' => 'Browse our vaping devices in Nairobi.',
            'meta_title' => 'Vape Devices Kenya | Vape Circuit',
            'meta_description' => 'Shop pods, kits and mods with guest checkout.',
            'image_path' => 'catalogue/categories/devices-cover',
        ]);
        $pods = $this->category('Pod Kits', $devices);

        $product = Product::factory()->create([
            'category_id' => $pods->id,
            'name' => 'Nebula Core Pod Kit',
            'slug' => 'nebula-core-pod-kit',
        ]);

        $seo = $this->seoProps('/shop/devices');
        $this->assertSame('Vape Devices Kenya | Vape Circuit', $seo['title']);
        $this->assertSame('Shop pods, kits and mods with guest checkout.', $seo['description']);
        $this->assertSame(url('/shop/devices'), $seo['canonical']);
        $this->assertSame('/media/catalogue/categories/devices-cover-960.jpg', $seo['image']);
        $this->assertSame('Devices', $seo['image_alt']);
        $this->assertSame('website', $seo['type']);
        $this->assertFalse($seo['noindex']);

        $this->assertCount(2, $seo['json_ld']);
        $this->assertJsonLdShape($seo['json_ld'][0]);
        $this->assertSame('BreadcrumbList', $seo['json_ld'][0]['@type']);
        $this->assertSame(['Home', 'Shop', 'Devices'], array_column($seo['json_ld'][0]['itemListElement'], 'name'));

        $collection = $seo['json_ld'][1];
        $this->assertJsonLdShape($collection);
        $this->assertSame('CollectionPage', $collection['@type']);
        $this->assertSame(url('/shop/devices'), $collection['url']);
        $this->assertSame('ItemList', $collection['mainEntity']['@type']);
        $this->assertSame(1, $collection['mainEntity']['numberOfItems']);
        $this->assertSame(url('/products/nebula-core-pod-kit'), $collection['mainEntity']['itemListElement'][0]['url']);

        // Child category falls back to "<name> in <parent name>" and scopes its items.
        $childSeo = $this->seoProps('/shop/devices/pod-kits');
        $this->assertSame('Pod Kits in Devices', $childSeo['title']);
        $this->assertSame(url('/shop/devices/pod-kits'), $childSeo['canonical']);
        $this->assertSame('/og-default.png', $childSeo['image']);
        $this->assertSame('Pod Kits', $childSeo['image_alt']);
        $this->assertSame(['Home', 'Shop', 'Devices', 'Pod Kits'], array_column($childSeo['json_ld'][0]['itemListElement'], 'name'));
        $this->assertSame(url('/products/nebula-core-pod-kit'), $childSeo['json_ld'][1]['mainEntity']['itemListElement'][0]['url']);

        // Deep link /shop/{child} canonical is still the child page URL.
        $redirect = $this->get('/shop/pod-kits');
        $redirect->assertStatus(301);
        $this->assertStringEndsWith('/shop/devices/pod-kits', $redirect->headers->get('Location'));

        // Empty category omits the CollectionPage node.
        $empty = $this->category('Empty Category');
        $emptySeo = $this->seoProps('/shop/empty-category');
        $this->assertSame('Empty Category', $emptySeo['title']);
        $this->assertCount(1, $emptySeo['json_ld']);
        $this->assertSame('BreadcrumbList', $emptySeo['json_ld'][0]['@type']);

        // Active filters mark the category as noindex while clean pages stay indexable.
        $filtered = $this->get('/shop/devices?brand[]=Nebula');
        $filtered->assertOk();
        $filteredProps = $filtered->viewData('page')['props'];
        $this->assertTrue($filteredProps['seo']['noindex']);
        $this->assertSame(url('/shop/devices'), $filteredProps['seo']['canonical']);

        $sorted = $this->get('/shop/devices?sort=price_asc');
        $sorted->assertOk();
        $this->assertFalse($sorted->viewData('page')['props']['seo']['noindex']);

        // Shop index.
        $shop = $this->seoProps('/shop');
        $this->assertSame('Shop vapes, pods and e-liquids', $shop['title']);
        $this->assertSame(url('/shop'), $shop['canonical']);
        $this->assertSame('website', $shop['type']);
        $this->assertSame('/og-default.png', $shop['image']);
        $this->assertFalse($shop['noindex']);
        $this->assertCount(1, $shop['json_ld']);
        $this->assertSame('BreadcrumbList', $shop['json_ld'][0]['@type']);
        $this->assertSame(['Home', 'Shop'], array_column($shop['json_ld'][0]['itemListElement'], 'name'));

        $shopSearch = $this->seoProps('/shop?q=mango');
        $this->assertSame('Search results for “mango”', $shopSearch['title']);
        $this->assertTrue($shopSearch['noindex']);
        $this->assertSame(url('/shop'), $shopSearch['canonical']);

        $this->assertNotNull($product->id);
        $this->assertNotNull($empty->id);
    }

    public function test_admin_product_and_category_forms_expose_editable_seo_fields(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $category = $this->category('Devices', null, [
            'meta_title' => 'Editable category title',
            'meta_description' => 'Editable category description',
        ]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'meta_title' => 'Editable product title',
            'meta_description' => 'Editable product description',
        ]);

        $this->actingAs($admin)
            ->get("/admin/categories/{$category->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/categories/form')
                ->where('category.meta_title', 'Editable category title')
                ->where('category.meta_description', 'Editable category description'));

        $this->actingAs($admin)
            ->get("/admin/products/{$product->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/products/form')
                ->where('product.meta_title', 'Editable product title')
                ->where('product.meta_description', 'Editable product description'));
    }
}
