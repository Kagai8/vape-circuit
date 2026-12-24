<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Redirect;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\CatalogueMedia;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminCatalogueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('public');
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    private function category(string $name, ?Category $parent = null): Category
    {
        return Category::factory()->create([
            'name' => $name,
            'slug' => str($name)->slug()->toString(),
            'parent_id' => $parent?->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function productPayload(Category $category, array $overrides = []): array
    {
        return array_replace_recursive([
            'name' => 'Nebula Core Pod Kit',
            'slug' => '',
            'category_id' => $category->id,
            'short_description' => 'A compact pod kit.',
            'description' => 'Long description for the Nebula Core Pod Kit.',
            'status' => Product::STATUS_PUBLISHED,
            'is_featured' => true,
            'meta_title' => 'Nebula Core Pod Kit | Vape Circuit',
            'meta_description' => 'Buy the Nebula Core Pod Kit in Nairobi.',
            'attributes' => [],
            'option_groups' => [],
            'variants' => [
                [
                    'id' => null,
                    'name' => null,
                    'sku' => 'CORE-10-BLUE',
                    'price' => '2500',
                    'compare_at_price' => null,
                    'stock' => '5',
                    'is_active' => true,
                    'options' => [],
                ],
            ],
        ], $overrides);
    }

    public function test_admin_can_create_a_category_with_image_seo_and_child_categories(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get('/admin/categories')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/categories/index')
                ->has('categories', 0));

        $response = $this->actingAs($admin)->post('/admin/categories', [
            'name' => 'Devices',
            'slug' => '',
            'parent_id' => '',
            'description' => 'All vaping devices.',
            'meta_title' => 'Vape Devices in Kenya',
            'meta_description' => 'Shop devices at Vape Circuit.',
            'is_active' => true,
            'image' => UploadedFile::fake()->image('devices.jpg', 1200, 900),
        ]);

        $response->assertRedirect('/admin/categories');
        $response->assertSessionHas('success', 'Category created.');

        $devices = Category::query()->where('name', 'Devices')->firstOrFail();
        $this->assertSame('devices', $devices->slug);
        $this->assertNull($devices->parent_id);
        $this->assertSame('Vape Devices in Kenya', $devices->meta_title);
        $this->assertTrue($devices->is_active);
        $this->assertNotNull($devices->image_path);
        $this->assertTrue(Storage::disk('public')->exists($devices->image_path.'-original.jpg'));

        foreach (CatalogueMedia::widths() as $width) {
            $this->assertTrue(Storage::disk('public')->exists(CatalogueMedia::derivativePath($devices->image_path, $width, 'jpg')));
            $this->assertTrue(Storage::disk('public')->exists(CatalogueMedia::derivativePath($devices->image_path, $width, 'webp')));
        }

        $this->actingAs($admin)->post('/admin/categories', [
            'name' => 'Pods',
            'slug' => 'pods',
            'parent_id' => $devices->id,
            'is_active' => true,
        ])->assertRedirect('/admin/categories');

        $pods = Category::query()->where('slug', 'pods')->firstOrFail();
        $this->assertSame($devices->id, $pods->parent_id);
        $this->assertSame('/shop/devices/pods', $pods->urlPath());

        $this->actingAs($admin)
            ->get('/admin/categories')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/categories/index')
                ->has('categories', 1)
                ->where('categories.0.name', 'Devices')
                ->has('categories.0.children', 1)
                ->where('categories.0.children.0.name', 'Pods')
                ->where('categories.0.image.alt', 'Devices'));

        $this->actingAs($admin)
            ->get("/admin/categories/{$devices->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/categories/form')
                ->where('category.has_children', true)
                ->where('category.image.alt', 'Devices')
                ->has('parents', 0));

        $this->actingAs($admin)
            ->get("/admin/categories/{$pods->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/categories/form')
                ->where('category.parent_id', $devices->id)
                ->where('category.has_children', false)
                ->has('parents', 1));
    }

    public function test_categories_can_be_reordered_updated_with_image_removal_and_enforce_parent_rules(): void
    {
        $admin = $this->admin();
        $devices = Category::factory()->create(['name' => 'Devices', 'slug' => 'devices', 'position' => 0]);
        $eLiquids = Category::factory()->create(['name' => 'E-Liquids', 'slug' => 'e-liquids', 'position' => 1]);
        $this->assertSame(0, $devices->position);
        $this->assertSame(1, $eLiquids->position);

        $this->actingAs($admin)
            ->post("/admin/categories/{$eLiquids->id}/move", ['direction' => 'up'])
            ->assertRedirect();
        $this->assertSame(0, $eLiquids->fresh()->position);
        $this->assertSame(1, $devices->fresh()->position);

        $this->actingAs($admin)
            ->post("/admin/categories/{$eLiquids->id}/move", ['direction' => 'up'])
            ->assertRedirect();
        $this->assertSame(0, $eLiquids->fresh()->position);

        $this->actingAs($admin)
            ->post('/admin/categories', [
                'name' => 'Pods',
                'slug' => 'pods',
                'parent_id' => $devices->id,
                'is_active' => true,
                'image' => UploadedFile::fake()->image('pods.png', 600, 600),
            ])
            ->assertRedirect('/admin/categories');

        $pods = Category::query()->where('slug', 'pods')->firstOrFail();
        $oldImage = $pods->image_path;
        $this->assertNotNull($oldImage);

        $this->actingAs($admin)
            ->put("/admin/categories/{$pods->id}", [
                'name' => 'Pod Systems',
                'slug' => '',
                'parent_id' => $devices->id,
                'description' => 'Updated description',
                'meta_title' => 'Pod Systems',
                'meta_description' => 'Shop pod systems.',
                'is_active' => false,
                'remove_image' => true,
            ])
            ->assertRedirect("/admin/categories/{$pods->id}/edit");

        $pods->refresh();
        $this->assertSame('Pod Systems', $pods->name);
        $this->assertSame('pods', $pods->slug);
        $this->assertFalse($pods->is_active);
        $this->assertNull($pods->image_path);
        $this->assertFalse(Storage::disk('public')->exists($oldImage.'-original.png'));
        $this->assertFalse(Storage::disk('public')->exists(CatalogueMedia::derivativePath($oldImage, 480, 'jpg')));

        // A category with children cannot become a child itself.
        $this->actingAs($admin)
            ->from("/admin/categories/{$devices->id}/edit")
            ->put("/admin/categories/{$devices->id}", [
                'name' => 'Devices',
                'slug' => 'devices',
                'parent_id' => $eLiquids->id,
                'is_active' => true,
            ])
            ->assertSessionHasErrors('parent_id');

        // Nesting deeper than one level is rejected.
        $this->actingAs($admin)
            ->from('/admin/categories/create')
            ->post('/admin/categories', [
                'name' => 'Refillable Pods',
                'slug' => 'refillable-pods',
                'parent_id' => $pods->id,
                'is_active' => true,
            ])
            ->assertSessionHasErrors('parent_id');

        // A category cannot be its own parent.
        $this->actingAs($admin)
            ->from("/admin/categories/{$pods->id}/edit")
            ->put("/admin/categories/{$pods->id}", [
                'name' => 'Pod Systems',
                'slug' => 'pods',
                'parent_id' => $pods->id,
                'is_active' => true,
            ])
            ->assertSessionHasErrors('parent_id');

        // Blocks deleting a category that still has children.
        $this->actingAs($admin)
            ->from('/admin/categories')
            ->delete("/admin/categories/{$devices->id}")
            ->assertSessionHasErrors('category');
        $this->assertDatabaseHas('categories', ['id' => $devices->id]);

        $product = Product::factory()->create(['category_id' => $pods->id]);

        // Blocks deleting a category that still has products.
        $this->actingAs($admin)
            ->from('/admin/categories')
            ->delete("/admin/categories/{$pods->id}")
            ->assertSessionHasErrors('category');
        $this->assertDatabaseHas('categories', ['id' => $pods->id]);

        $product->delete();

        $this->actingAs($admin)
            ->delete("/admin/categories/{$pods->id}")
            ->assertRedirect('/admin/categories');
        $this->assertDatabaseMissing('categories', ['id' => $pods->id]);

        $this->actingAs($admin)
            ->delete("/admin/categories/{$devices->id}")
            ->assertRedirect('/admin/categories');
        $this->assertDatabaseMissing('categories', ['id' => $devices->id]);
    }

    public function test_admin_can_create_a_product_with_variants_attributes_and_stock_history(): void
    {
        $admin = $this->admin();
        $root = $this->category('Devices');
        $child = $this->category('Pod Kits', $root);
        $nicotine = Attribute::factory()->number('mg')->create(['name' => 'Nicotine', 'slug' => 'nicotine', 'position' => 3]);
        $sealed = Attribute::factory()->boolean()->create(['name' => 'Sealed', 'slug' => 'sealed', 'position' => 4]);

        $payload = $this->productPayload($child, [
            'attributes' => [
                'brand' => 'Nebula',
                'flavour' => 'Mango',
                'nicotine' => '20',
                'sealed' => '1',
            ],
            'option_groups' => [
                ['name' => 'Strength', 'values' => ['10mg', '20mg']],
                ['name' => 'Colour', 'values' => ['Blue', 'Red']],
            ],
        ]);

        $payload['variants'] = [
            ['sku' => 'CORE-10-BLUE', 'price' => '2500', 'compare_at_price' => '3000', 'stock' => '5', 'is_active' => true, 'options' => [0 => '10mg', 1 => 'Blue']],
            ['sku' => 'CORE-10-RED', 'price' => '2500', 'compare_at_price' => null, 'stock' => '0', 'is_active' => true, 'options' => [0 => '10mg', 1 => 'Red']],
            ['sku' => 'CORE-20-BLUE', 'price' => '2700', 'compare_at_price' => null, 'stock' => '3', 'is_active' => true, 'options' => [0 => '20mg', 1 => 'Blue']],
            ['sku' => 'CORE-20-RED', 'price' => '2800', 'compare_at_price' => null, 'stock' => '2', 'is_active' => false, 'options' => [0 => '20mg', 1 => 'Red']],
        ];

        $response = $this->actingAs($admin)->post('/admin/products', $payload);
        $product = Product::query()->where('slug', 'nebula-core-pod-kit')->firstOrFail();
        $response->assertRedirect('/admin/products');
        $response->assertSessionHas('success', "Product “{$product->name}” created. It’s at the top of the list.");

        $this->assertSame($child->id, $product->category_id);
        $this->assertSame(Product::STATUS_PUBLISHED, $product->status);
        $this->assertTrue($product->is_featured);
        $this->assertSame('Nebula Core Pod Kit | Vape Circuit', $product->meta_title);
        $this->assertCount(2, $product->optionGroups);
        $this->assertCount(4, $product->variants);
        $this->assertSame(4, $product->variants->pluck('option_signature')->unique()->count());
        $this->assertSame(8, \DB::table('product_variant_options')->whereIn('product_variant_id', $product->variants->pluck('id'))->count());
        $this->assertDatabaseHas('product_attribute_values', [
            'product_id' => $product->id,
            'attribute_id' => $nicotine->id,
            'numeric_value' => 20,
        ]);
        $this->assertDatabaseHas('product_attribute_values', [
            'product_id' => $product->id,
            'attribute_id' => $sealed->id,
            'boolean_value' => true,
        ]);
        $this->assertDatabaseHas('product_attribute_values', [
            'product_id' => $product->id,
            'value' => 'Nebula',
        ]);

        $movements = StockMovement::query()
            ->whereIn('product_variant_id', $product->variants->pluck('id'))
            ->orderBy('id')
            ->get();
        $this->assertCount(3, $movements);
        $this->assertSame(['initial'], $movements->pluck('reason')->unique()->values()->all());
        $this->assertEqualsCanonicalizing([5, 3, 2], $movements->pluck('stock_after')->all());
        $this->assertSame($admin->id, $movements->first()->user_id);

        $this->actingAs($admin)
            ->get("/admin/products/{$product->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/products/form')
                ->where('product.slug', 'nebula-core-pod-kit')
                ->where('product.attributes.nicotine', '20')
                ->where('product.attributes.sealed', '1')
                ->has('product.option_groups', 2)
                ->has('product.option_groups.0.values', 2)
                ->has('product.variants', 4)
                ->has('stock_movements', 3));

        $this->actingAs($admin)
            ->get('/admin/products')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/products/index')
                ->where('products.data.0.slug', 'nebula-core-pod-kit')
                ->where('products.data.0.total_stock', 10));

        $this->get("/products/{$product->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Product')
                ->where('product.name', 'Nebula Core Pod Kit')
                ->has('product.variants', 3));

        $this->get('/shop')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Shop')
                ->where('products.data.0.slug', 'nebula-core-pod-kit')
                ->where('products.data.0.price.label', 'From KES 2,500')
                ->where('products.data.0.price.min', 2500)
                ->where('products.data.0.price.max', 2700));
    }

    public function test_updating_a_product_logs_stock_changes_and_creates_a_301_redirect_when_the_slug_changes(): void
    {
        $admin = $this->admin();
        $category = $this->category('Devices');

        $create = $this->actingAs($admin)->post('/admin/products', $this->productPayload($category, [
            'name' => 'Nebula Core Pod Kit',
            'slug' => 'nebula-core-pod-kit',
            'option_groups' => [
                ['name' => 'Strength', 'values' => ['10mg', '20mg']],
            ],
            'variants' => [
                ['sku' => 'CORE-10', 'price' => '2500', 'stock' => '5', 'options' => [0 => '10mg']],
                ['sku' => 'CORE-20', 'price' => '2700', 'stock' => '4', 'options' => [0 => '20mg']],
            ],
        ]));
        $create->assertSessionHasNoErrors();

        $product = Product::query()->where('slug', 'nebula-core-pod-kit')->firstOrFail();
        $create->assertRedirect('/admin/products');

        // Creating a second product with a duplicate explicit slug is rejected by validation.
        $this->actingAs($admin)
            ->from('/admin/products/create')
            ->post('/admin/products', $this->productPayload($category, [
                'name' => 'Another Kit',
                'slug' => 'nebula-core-pod-kit',
                'variants' => [
                    ['sku' => 'OTHER-KIT-1', 'price' => '2500', 'stock' => '5', 'options' => []],
                ],
            ]))
            ->assertSessionHasErrors('slug');

        $this->assertSame(1, Product::query()->where('slug', 'nebula-core-pod-kit')->count());
        $variants = $product->variants()->orderBy('position')->get()->keyBy('sku');
        $this->assertCount(2, $variants);

        $response = $this->actingAs($admin)->put("/admin/products/{$product->id}", [
            'name' => 'Nebula Core Pod Kit V2',
            'slug' => 'nebula-core-v2',
            'category_id' => $category->id,
            'short_description' => 'Updated summary.',
            'description' => 'Updated description.',
            'status' => Product::STATUS_PUBLISHED,
            'is_featured' => false,
            'meta_title' => '',
            'meta_description' => '',
            'stock_note' => 'Stock count after delivery',
            'attributes' => [],
            'option_groups' => [
                ['name' => 'Strength', 'values' => ['10mg', '20mg']],
            ],
            'variants' => [
                ['id' => $variants['CORE-10']->id, 'name' => '10mg', 'sku' => 'CORE-10', 'price' => '2600', 'compare_at_price' => '2999', 'stock' => '7', 'is_active' => true, 'options' => [0 => '10mg']],
                ['id' => $variants['CORE-20']->id, 'name' => '20mg', 'sku' => 'CORE-20', 'price' => '2700', 'compare_at_price' => null, 'stock' => '4', 'is_active' => true, 'options' => [0 => '20mg']],
            ],
        ]);

        $response->assertRedirect('/admin/products');
        $response->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame('nebula-core-v2', $product->slug);
        $this->assertSame('Nebula Core Pod Kit V2', $product->name);
        $this->assertFalse($product->is_featured);

        $ten = ProductVariant::query()->findOrFail($variants['CORE-10']->id);
        $twenty = ProductVariant::query()->findOrFail($variants['CORE-20']->id);
        $this->assertSame('2600.00', (string) $ten->price);
        $this->assertSame('2999.00', (string) $ten->compare_at_price);
        $this->assertSame(7, $ten->stock);
        $this->assertSame(4, $twenty->stock);

        $manual = StockMovement::query()
            ->where('product_variant_id', $ten->id)
            ->where('reason', 'manual')
            ->get();
        $this->assertCount(1, $manual);
        $this->assertSame(2, $manual->first()->quantity);
        $this->assertSame(7, $manual->first()->stock_after);
        $this->assertSame('Stock count after delivery', $manual->first()->note);
        $this->assertSame($admin->id, $manual->first()->user_id);
        $this->assertSame(0, StockMovement::query()->where('product_variant_id', $twenty->id)->where('reason', 'manual')->count());

        $redirect = Redirect::query()->where('old_path', '/products/nebula-core-pod-kit')->first();
        $this->assertNotNull($redirect);
        $this->assertSame('/products/nebula-core-v2', $redirect->new_path);
        $this->assertSame(301, $redirect->status_code);

        $this->get('/products/nebula-core-pod-kit')
            ->assertRedirect('/products/nebula-core-v2')
            ->assertStatus(301);

        $this->get('/products/nebula-core-v2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Product')->where('product.slug', 'nebula-core-v2'));
    }

    public function test_product_editor_rejects_duplicate_skus_invalid_options_and_bad_compare_prices(): void
    {
        $admin = $this->admin();
        $category = $this->category('Devices');
        $other = Product::factory()->withoutDefaultVariant()->create(['category_id' => $category->id]);
        ProductVariant::factory()->create(['product_id' => $other->id, 'sku' => 'TAKEN-SKU']);

        $base = $this->productPayload($category, [
            'option_groups' => [
                ['name' => 'Strength', 'values' => ['10mg', '20mg']],
            ],
        ]);

        $this->actingAs($admin)
            ->from('/admin/products/create')
            ->post('/admin/products', [
                ...$base,
                'variants' => [
                    ['sku' => 'DUP-1', 'price' => '2000', 'compare_at_price' => '1500', 'stock' => '1', 'options' => [0 => '10mg']],
                    ['sku' => 'DUP-1', 'price' => '2000', 'compare_at_price' => null, 'stock' => '1', 'options' => [0 => '10mg']],
                    ['sku' => 'OTHER-1', 'price' => '2000', 'compare_at_price' => null, 'stock' => '1', 'options' => [0 => '30mg']],
                    ['sku' => 'TAKEN-SKU', 'price' => '2000', 'compare_at_price' => null, 'stock' => '1', 'options' => []],
                ],
            ])
            ->assertSessionHasErrors([
                'variants.1.sku',
                'variants.0.compare_at_price',
                'variants.1.options',
                'variants.2.options',
                'variants.3.sku',
                'variants.3.options',
            ]);

        $this->actingAs($admin)
            ->from('/admin/products/create')
            ->post('/admin/products', [
                ...$base,
                'attributes' => ['not_a_real_attribute' => 'x'],
                'option_groups' => [
                    ['name' => 'Strength', 'values' => ['10mg', '10mg']],
                    ['name' => 'strength', 'values' => ['20mg']],
                ],
            ])
            ->assertSessionHasErrors([
                'attributes.not_a_real_attribute',
                'option_groups.0.values.1',
                'option_groups.1.name',
            ]);

        $this->actingAs($admin)
            ->from('/admin/products/create')
            ->post('/admin/products', [
                ...$base,
                'option_groups' => [],
                'variants' => [
                    ['sku' => 'NO-GROUP-1', 'price' => '2000', 'stock' => '1', 'options' => []],
                    ['sku' => 'NO-GROUP-2', 'price' => '2000', 'stock' => '1', 'options' => []],
                ],
            ])
            ->assertSessionHasErrors(['variants']);

        $this->actingAs($admin)
            ->from('/admin/products/create')
            ->post('/admin/products', [
                ...$base,
                'variants' => [
                    ['sku' => '', 'price' => 'abc', 'stock' => '-1'],
                ],
            ])
            ->assertSessionHasErrors(['variants.0.sku', 'variants.0.price', 'variants.0.stock']);

        $this->assertSame(0, Product::query()->where('name', 'Nebula Core Pod Kit')->count());
    }

    public function test_product_creation_respects_the_products_per_category_limit(): void
    {
        config()->set('catalogue.products_per_category_limit', 1);

        $admin = $this->admin();
        $category = $this->category('Devices');
        Product::factory()->create(['category_id' => $category->id]);

        $this->actingAs($admin)
            ->from('/admin/products/create')
            ->post('/admin/products', $this->productPayload($category))
            ->assertSessionHasErrors('category_id');

        $this->assertSame(1, Product::query()->where('category_id', $category->id)->count());
    }

    public function test_product_images_support_upload_primary_selection_ordering_alt_text_and_rejection(): void
    {
        $admin = $this->admin();
        $product = Product::factory()->withoutDefaultVariant()->create();
        $editUrl = "/admin/products/{$product->id}/edit";

        $this->actingAs($admin)
            ->from($editUrl)
            ->post("/admin/products/{$product->id}/images", [
                'image' => UploadedFile::fake()->image('front.jpg', 1200, 900),
                'alt_text' => 'Nebula Core front view',
                'is_primary' => false,
            ])
            ->assertRedirect($editUrl)
            ->assertSessionHasNoErrors();

        $first = ProductImage::query()->where('product_id', $product->id)->firstOrFail();
        $this->assertTrue($first->is_primary);
        $this->assertSame('Nebula Core front view', $first->alt_text);
        $this->assertSame(1200, $first->width);
        $this->assertSame(900, $first->height);
        $this->assertTrue(Storage::disk('public')->exists($first->original_path));
        foreach (CatalogueMedia::widths() as $width) {
            $this->assertTrue(Storage::disk('public')->exists(CatalogueMedia::derivativePath($first->path, $width, 'jpg')));
            $this->assertTrue(Storage::disk('public')->exists(CatalogueMedia::derivativePath($first->path, $width, 'webp')));
        }

        $this->actingAs($admin)
            ->from($editUrl)
            ->post("/admin/products/{$product->id}/images", [
                'image' => UploadedFile::fake()->image('side.webp', 800, 800),
                'alt_text' => 'Nebula Core side view',
                'is_primary' => true,
            ])
            ->assertRedirect($editUrl)
            ->assertSessionHasNoErrors();

        $images = ProductImage::query()->where('product_id', $product->id)->orderBy('position')->get();
        $this->assertCount(2, $images);
        $second = $images[1];
        $this->assertTrue($second->is_primary);
        $this->assertFalse($first->fresh()->is_primary);
        $this->assertSame(1, $second->position);

        // Invalid uploads are rejected and stored files are untouched.
        $this->actingAs($admin)
            ->from($editUrl)
            ->post("/admin/products/{$product->id}/images", [
                'image' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
                'alt_text' => 'Not an image',
            ])
            ->assertSessionHasErrors('image');

        $this->actingAs($admin)
            ->from($editUrl)
            ->post("/admin/products/{$product->id}/images", [
                'image' => UploadedFile::fake()->image('extra.jpg', 400, 400),
                'alt_text' => '',
            ])
            ->assertSessionHasErrors('alt_text');

        $this->actingAs($admin)
            ->from($editUrl)
            ->post("/admin/products/{$product->id}/images", [
                'image' => UploadedFile::fake()->createWithContent('corrupt.jpg', 'this is not really an image'),
                'alt_text' => 'Corrupt file',
            ])
            ->assertSessionHasErrors('image');

        $this->assertSame(2, ProductImage::query()->where('product_id', $product->id)->count());

        // Alt text can be updated and primary switched via dedicated endpoint.
        $this->actingAs($admin)
            ->from($editUrl)
            ->patch("/admin/products/{$product->id}/images/{$first->id}", [
                'alt_text' => 'Updated alt text',
                'is_primary' => true,
            ])
            ->assertRedirect($editUrl)
            ->assertSessionHasNoErrors();

        $this->assertSame('Updated alt text', $first->fresh()->alt_text);
        $this->assertTrue($first->fresh()->is_primary);
        $this->assertFalse($second->fresh()->is_primary);

        $this->actingAs($admin)
            ->from($editUrl)
            ->post("/admin/products/{$product->id}/images/{$second->id}/primary")
            ->assertRedirect($editUrl);
        $this->assertTrue($second->fresh()->is_primary);

        $this->actingAs($admin)
            ->from($editUrl)
            ->post("/admin/products/{$product->id}/images/{$second->id}/move", ['direction' => 'up'])
            ->assertRedirect($editUrl);

        $ordered = ProductImage::query()->where('product_id', $product->id)->orderBy('position')->pluck('id')->all();
        $this->assertSame([$second->id, $first->id], $ordered);

        $secondPath = $second->path;
        $secondOriginal = $second->original_path;

        $this->actingAs($admin)
            ->from($editUrl)
            ->delete("/admin/products/{$product->id}/images/{$second->id}")
            ->assertRedirect($editUrl);

        $this->assertDatabaseMissing('product_images', ['id' => $second->id]);
        $this->assertFalse(Storage::disk('public')->exists($secondOriginal));
        $this->assertFalse(Storage::disk('public')->exists(CatalogueMedia::derivativePath($secondPath, 480, 'jpg')));

        $remaining = ProductImage::query()->where('product_id', $product->id)->get();
        $this->assertCount(1, $remaining);
        $this->assertTrue($remaining->first()->is_primary);
        $this->assertSame($first->id, $remaining->first()->id);

        $this->actingAs($admin)
            ->get($editUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/products/form')
                ->has('product.images', 1)
                ->where('product.images.0.alt', 'Updated alt text')
                ->where('product.images.0.is_primary', true));
    }

    public function test_stock_adjustments_are_validated_and_logged(): void
    {
        $admin = $this->admin();
        $product = Product::factory()->withoutDefaultVariant()->create();
        $variant = ProductVariant::factory()->create([
            'product_id' => $product->id,
            'sku' => 'STOCK-1',
            'stock' => 5,
        ]);
        $editUrl = "/admin/products/{$product->id}/edit";

        $this->actingAs($admin)
            ->from($editUrl)
            ->post("/admin/variants/{$variant->id}/stock", [
                'delta' => -2,
                'note' => 'Damaged units',
            ])
            ->assertRedirect($editUrl)
            ->assertSessionHasNoErrors();

        $this->assertSame(3, $variant->fresh()->stock);

        $movement = StockMovement::query()->where('product_variant_id', $variant->id)->firstOrFail();
        $this->assertSame(-2, $movement->quantity);
        $this->assertSame(3, $movement->stock_after);
        $this->assertSame('manual', $movement->reason);
        $this->assertSame('Damaged units', $movement->note);
        $this->assertSame($admin->id, $movement->user_id);

        $this->actingAs($admin)
            ->from($editUrl)
            ->post("/admin/variants/{$variant->id}/stock", ['delta' => -10])
            ->assertSessionHasErrors('delta');

        $this->actingAs($admin)
            ->from($editUrl)
            ->post("/admin/variants/{$variant->id}/stock", [])
            ->assertSessionHasErrors(['delta' => 'Enter how many units to add (e.g. 12) or remove (e.g. -2).']);

        $this->assertSame(3, $variant->fresh()->stock);

        foreach ([0, 'abc', 1000001] as $invalidDelta) {
            $this->actingAs($admin)
                ->from($editUrl)
                ->post("/admin/variants/{$variant->id}/stock", ['delta' => $invalidDelta])
                ->assertSessionHasErrors('delta');
        }

        $this->assertSame(1, StockMovement::query()->where('product_variant_id', $variant->id)->count());

        $this->actingAs($admin)
            ->from($editUrl)
            ->post("/admin/variants/{$variant->id}/stock", ['delta' => 4, 'note' => '  '])
            ->assertRedirect($editUrl)
            ->assertSessionHasNoErrors();

        $this->assertSame(7, $variant->fresh()->stock);
        $latest = StockMovement::query()->where('product_variant_id', $variant->id)->orderByDesc('id')->firstOrFail();
        $this->assertSame(4, $latest->quantity);
        $this->assertSame(7, $latest->stock_after);
        $this->assertNull($latest->note);

        $this->actingAs($admin)
            ->get($editUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/products/form')
                ->has('stock_movements', 2)
                ->where('stock_movements.0.quantity', 4)
                ->where('stock_movements.0.sku', 'STOCK-1'));
    }

    public function test_attributes_can_be_managed_in_the_admin(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get('/admin/attributes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/attributes/index')
                ->has('attributes.data', 2)
                ->where('attributes.total', 2)
                ->where('attributes.per_page', 20));

        $this->actingAs($admin)
            ->post('/admin/attributes', [
                'name' => 'Battery Capacity',
                'slug' => '',
                'type' => Attribute::TYPE_NUMBER,
                'unit' => 'mAh',
                'is_filterable' => true,
                'position' => '9',
            ])
            ->assertRedirect('/admin/attributes')
            ->assertSessionHas('success', 'Attribute created.');

        $attribute = Attribute::query()->where('slug', 'battery-capacity')->firstOrFail();
        $this->assertSame(Attribute::TYPE_NUMBER, $attribute->type);
        $this->assertSame('mAh', $attribute->unit);
        $this->assertTrue($attribute->is_filterable);
        $this->assertSame(9, $attribute->position);

        $this->actingAs($admin)
            ->put("/admin/attributes/{$attribute->id}", [
                'name' => 'Battery Capacity',
                'slug' => 'battery-capacity',
                'type' => Attribute::TYPE_NUMBER,
                'unit' => 'mAh',
                'is_filterable' => false,
                'position' => '9',
            ])
            ->assertRedirect('/admin/attributes');

        $this->assertFalse($attribute->fresh()->is_filterable);

        $product = Product::factory()->create();
        ProductAttributeValue::create([
            'product_id' => $product->id,
            'attribute_id' => $attribute->id,
            'numeric_value' => 1000,
        ]);

        $this->actingAs($admin)
            ->from("/admin/attributes/{$attribute->id}/edit")
            ->put("/admin/attributes/{$attribute->id}", [
                'name' => 'Battery Capacity',
                'slug' => 'battery-capacity',
                'type' => Attribute::TYPE_TEXT,
                'position' => '9',
            ])
            ->assertSessionHasErrors('type');

        $this->actingAs($admin)
            ->from('/admin/attributes')
            ->delete("/admin/attributes/{$attribute->id}")
            ->assertSessionHasErrors('attribute');

        ProductAttributeValue::query()->where('attribute_id', $attribute->id)->delete();

        $this->actingAs($admin)
            ->delete("/admin/attributes/{$attribute->id}")
            ->assertRedirect('/admin/attributes');

        $this->assertDatabaseMissing('attributes', ['id' => $attribute->id]);
    }

    public function test_admin_can_preview_a_draft_product_with_all_variants_while_public_page_stays_hidden(): void
    {
        $admin = $this->admin();
        $category = $this->category('Pod Kits');
        $product = Product::factory()->draft()->create([
            'category_id' => $category->id,
            'name' => 'Draft Orbit Kit',
            'slug' => 'draft-orbit-kit',
        ]);
        $inactive = ProductVariant::factory()->inactive()->create([
            'product_id' => $product->id,
            'name' => 'Retired colour',
            'sku' => 'ORBIT-RETIRED',
        ]);

        $this->actingAs($admin)
            ->get("/products/{$product->slug}")
            ->assertNotFound();

        $this->actingAs($admin)
            ->get(route('admin.products.preview', $product))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Product')
                ->where('preview', true)
                ->where('edit_url', route('admin.products.edit', $product))
                ->where('product.id', $product->id)
                ->where('product.slug', 'draft-orbit-kit')
                ->where('seo.noindex', true)
                ->where('seo.canonical', route('admin.products.preview', $product))
                ->has('product.variants', 2)
                ->where('product.variants.1.id', $inactive->id)
                ->where('product.variants.1.is_active', false));

        $this->actingAs($admin)
            ->get(route('admin.products.preview', $product))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('product.in_stock', true)
                ->where('product.default_variant_id', fn ($id) => $id !== $inactive->id));
    }

    public function test_admin_cannot_delete_a_product_that_still_has_stock(): void
    {
        $admin = $this->admin();
        $product = Product::factory()->create(['status' => Product::STATUS_DRAFT]);

        $this->actingAs($admin)
            ->delete(route('admin.products.destroy', $product))
            ->assertSessionHasErrors('product');

        $this->assertDatabaseHas('products', ['id' => $product->id]);
        $this->assertSame(1, $product->variants()->count());
    }

    public function test_admin_cannot_delete_a_product_linked_to_an_order_item(): void
    {
        $admin = $this->admin();
        $product = Product::factory()->create(['status' => Product::STATUS_DRAFT]);
        $variant = $product->variants()->firstOrFail();
        $variant->update(['stock' => 0]);
        $order = Order::factory()->create();

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'product_name' => $product->name,
            'variant_name' => $variant->name,
            'sku' => $variant->sku,
            'unit_price' => 2500,
            'quantity' => 1,
            'line_total' => 2500,
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.products.destroy', $product))
            ->assertSessionHasErrors('product');

        $this->assertDatabaseHas('products', ['id' => $product->id]);
        $this->assertDatabaseHas('order_items', ['product_id' => $product->id]);
    }

    public function test_admin_can_delete_an_unused_zero_stock_product_and_its_images(): void
    {
        $admin = $this->admin();
        $product = Product::factory()->create(['status' => Product::STATUS_DRAFT]);
        $variant = $product->variants()->firstOrFail();
        $variant->update(['stock' => 0]);

        $image = ProductImage::factory()->create([
            'product_id' => $product->id,
            'path' => 'catalogue/products/test/orbit',
            'original_path' => 'catalogue/products/test/orbit-original.jpg',
        ]);

        $disk = Storage::disk('public');
        $disk->put('catalogue/products/test/orbit-original.jpg', 'original');

        foreach (CatalogueMedia::widths() as $width) {
            foreach (['jpg', 'webp'] as $format) {
                $disk->put(CatalogueMedia::derivativePath($image->path, $width, $format), 'derivative');
            }
        }

        $this->actingAs($admin)
            ->delete(route('admin.products.destroy', $product))
            ->assertRedirect(route('admin.products.index'))
            ->assertSessionHas('success', "Product “{$product->name}” deleted.");

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseMissing('product_variants', ['id' => $variant->id]);
        $this->assertDatabaseMissing('product_images', ['id' => $image->id]);
        $this->assertDatabaseHas('admin_activity_logs', [
            'action' => 'product.deleted',
            'subject_id' => null,
        ]);

        $log = \App\Models\AdminActivityLog::query()->where('action', 'product.deleted')->firstOrFail();
        $this->assertSame($product->id, $log->properties['product_id'] ?? null);
        $this->assertSame($product->slug, $log->properties['slug'] ?? null);
        $this->assertSame(1, $log->properties['variants'] ?? null);

        $disk->assertMissing('catalogue/products/test/orbit-original.jpg');
        $disk->assertMissing(CatalogueMedia::derivativePath($image->path, 480, 'jpg'));
        $disk->assertMissing(CatalogueMedia::derivativePath($image->path, 960, 'webp'));
    }

    public function test_catalogue_admin_routes_enforce_roles_and_permissions(): void
    {
        $this->get('/admin/products')->assertRedirect('/login');
        $this->get('/admin/categories')->assertRedirect('/login');
        $this->get('/admin/imports')->assertRedirect('/login');

        $customer = User::factory()->create();

        foreach (['/admin/products', '/admin/products/create', '/admin/categories', '/admin/attributes', '/admin/imports'] as $url) {
            $this->actingAs($customer)->get($url)->assertForbidden();
        }

        $previewProduct = Product::factory()->draft()->create();
        $this->actingAs($customer)
            ->get(route('admin.products.preview', $previewProduct))
            ->assertForbidden();
        $this->actingAs($customer)
            ->delete(route('admin.products.destroy', $previewProduct))
            ->assertForbidden();

        $staff = User::factory()->create();
        $staff->assignRole('staff');

        foreach (['/admin/products', '/admin/products/create', '/admin/categories', '/admin/categories/create', '/admin/attributes', '/admin/attributes/create'] as $url) {
            $this->actingAs($staff)->get($url)->assertOk();
        }

        $this->actingAs($staff)
            ->get(route('admin.products.preview', $previewProduct))
            ->assertOk();

        $this->actingAs($staff)->get('/admin/imports')->assertForbidden();
        $this->actingAs($staff)->get('/admin/imports/template')->assertForbidden();

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->get('/admin/imports')->assertOk();
        $this->actingAs($admin)->get('/admin/imports/template')->assertOk();
    }
}
