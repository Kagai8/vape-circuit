<?php

namespace Database\Seeders;

use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\ProductImage;
use App\Models\StockMovement;
use App\Services\Catalogue\ImagePipeline;
use App\Services\Content\ContentCache;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class DevCatalogueSeeder extends Seeder
{
    /**
     * @var array<string, list<string>>
     */
    private const IMAGE_POOLS = [
        'devices' => ['by-product1.jpg', 'by-product2.jpg', 'by-product3.jpg', 'by-product5.jpg', 'by-equipment.jpg', 'pdm-1.jpg'],
        'e-liquids' => ['by-monkey.jpg', 'by-eliquidshop.jpg', 'cc0-4.jpg', 'cc0-6.jpg', 'by-product3.jpg'],
        'pods-coils' => ['by-rda.jpg', 'by-product1.jpg', 'by-product2.jpg', 'by-equipment.jpg', 'cc0-3.jpg'],
        'accessories' => ['by-zippo1.jpg', 'by-zippo2.jpg', 'cc0-5.jpg', 'cc0-6.jpg', 'pdm-1.jpg'],
    ];

    /**
     * Seed a local development catalogue for manual testing. Not for production.
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DevCatalogueSeeder is only available in local and testing environments.');
        }

        $pipeline = app(ImagePipeline::class);
        $adminId = DB::table('users')->where('email', 'quincykagai@gmail.com')->value('id')
            ?? DB::table('users')->orderBy('id')->value('id');

        DB::transaction(function () use ($pipeline, $adminId): void {
            $attributes = $this->seedAttributes();
            $categories = $this->seedCategories($pipeline);

            foreach ($this->products() as $index => $definition) {
                $this->seedProduct($definition, $index, $categories, $attributes, $pipeline, $adminId ? (int) $adminId : null);
            }
        });

        ContentCache::flush();
    }

    /**
     * @return array<string, Attribute>
     */
    private function seedAttributes(): array
    {
        $definitions = [
            ['name' => 'Brand', 'slug' => 'brand', 'type' => Attribute::TYPE_TEXT, 'unit' => null, 'position' => 1],
            ['name' => 'Flavour', 'slug' => 'flavour', 'type' => Attribute::TYPE_TEXT, 'unit' => null, 'position' => 2],
        ];

        $attributes = [];

        foreach ($definitions as $definition) {
            $attributes[$definition['slug']] = Attribute::query()->updateOrCreate(
                ['slug' => $definition['slug']],
                [
                    'name' => $definition['name'],
                    'type' => $definition['type'],
                    'unit' => $definition['unit'],
                    'is_filterable' => true,
                    'position' => $definition['position'],
                ],
            );
        }

        return $attributes;
    }

    /**
     * @return array<string, Category>
     */
    private function seedCategories(ImagePipeline $pipeline): array
    {
        $roots = [
            ['name' => 'Devices', 'slug' => 'devices', 'description' => 'Pod systems, pens and starter kits for every routine.', 'position' => 1, 'image' => 'by-product1.jpg'],
            ['name' => 'E-liquids', 'slug' => 'e-liquids', 'description' => 'Nic salts and freebase blends in fruit, menthol and dessert flavours.', 'position' => 2, 'image' => 'by-eliquidshop.jpg'],
            ['name' => 'Pods & coils', 'slug' => 'pods-coils', 'description' => 'Replacement pods and coils to keep your device running fresh.', 'position' => 3, 'image' => 'by-rda.jpg'],
            ['name' => 'Accessories', 'slug' => 'accessories', 'description' => 'Batteries, chargers, sleeves and cases for on-the-go vaping.', 'position' => 4, 'image' => 'by-zippo1.jpg'],
        ];

        $children = [
            ['parent' => 'devices', 'name' => 'Pod systems', 'slug' => 'pod-systems', 'description' => 'Pocket-friendly pod kits with refillable pods.', 'position' => 1],
            ['parent' => 'devices', 'name' => 'Pens & starter kits', 'slug' => 'pens-starter-kits', 'description' => 'Complete starter kits and pen-style devices.', 'position' => 2],
            ['parent' => 'e-liquids', 'name' => 'Nic salts', 'slug' => 'nic-salts', 'description' => 'Smooth, fast-acting nicotine salts.', 'position' => 1],
            ['parent' => 'e-liquids', 'name' => 'Freebase', 'slug' => 'freebase', 'description' => 'Classic freebase e-liquids for sub-ohm setups.', 'position' => 2],
            ['parent' => 'pods-coils', 'name' => 'Replacement pods', 'slug' => 'replacement-pods', 'description' => 'Genuine replacement pods for popular pod systems.', 'position' => 1],
            ['parent' => 'pods-coils', 'name' => 'Coils', 'slug' => 'coils', 'description' => 'Replacement coil heads in a range of resistances.', 'position' => 2],
            ['parent' => 'accessories', 'name' => 'Batteries & chargers', 'slug' => 'batteries-chargers', 'description' => 'Safe cells and reliable charging.', 'position' => 1],
            ['parent' => 'accessories', 'name' => 'Cases & storage', 'slug' => 'cases-storage', 'description' => 'Carry and protect your setup.', 'position' => 2],
        ];

        $map = [];

        foreach ($roots as $root) {
            $category = Category::query()->updateOrCreate(
                ['slug' => $root['slug']],
                [
                    'parent_id' => null,
                    'name' => $root['name'],
                    'description' => $root['description'],
                    'meta_title' => $root['name'].' | Vape Circuit',
                    'meta_description' => $root['description'],
                    'position' => $root['position'],
                    'is_active' => true,
                ],
            );

            if ($category->image_path === null) {
                $stored = $this->storeImage($pipeline, "catalogue/categories/{$category->id}", $root['image']);
                $category->forceFill(['image_path' => $stored['path']])->save();
            }

            $map[$root['slug']] = $category;
        }

        foreach ($children as $child) {
            $map[$child['slug']] = Category::query()->updateOrCreate(
                ['slug' => $child['slug']],
                [
                    'parent_id' => $map[$child['parent']]->id,
                    'name' => $child['name'],
                    'description' => $child['description'],
                    'meta_title' => $child['name'].' | Vape Circuit',
                    'meta_description' => $child['description'],
                    'position' => $child['position'],
                    'is_active' => true,
                ],
            );
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @param  array<string, Category>  $categories
     * @param  array<string, Attribute>  $attributes
     */
    private function seedProduct(
        array $definition,
        int $index,
        array $categories,
        array $attributes,
        ImagePipeline $pipeline,
        ?int $adminId,
    ): void {
        $product = Product::query()->updateOrCreate(
            ['slug' => $definition['slug']],
            [
                'category_id' => $categories[$definition['category']]->id,
                'name' => $definition['name'],
                'short_description' => $definition['short_description'],
                'description' => $definition['description'],
                'status' => $definition['status'] ?? Product::STATUS_PUBLISHED,
                'is_featured' => (bool) ($definition['featured'] ?? false),
                'meta_title' => $definition['name'].' | Vape Circuit',
                'meta_description' => Str::limit($definition['short_description'], 155),
            ],
        );

        foreach (($definition['attributes'] ?? []) as $slug => $value) {
            if (! isset($attributes[$slug])) {
                continue;
            }

            ProductAttributeValue::query()->updateOrCreate(
                ['product_id' => $product->id, 'attribute_id' => $attributes[$slug]->id],
                ['value' => $value],
            );
        }

        if ($product->variants()->doesntExist()) {
            $product->optionGroups()->delete();
            $groupModels = [];

            foreach (($definition['option_groups'] ?? []) as $groupPosition => $group) {
                $groupModel = $product->optionGroups()->create([
                    'name' => $group['name'],
                    'position' => $groupPosition,
                ]);
                $values = [];

                foreach ($group['values'] as $valuePosition => $value) {
                    $values[mb_strtolower($value)] = $groupModel->values()->create([
                        'value' => $value,
                        'position' => $valuePosition,
                    ]);
                }

                $groupModels[] = ['model' => $groupModel, 'values' => $values];
            }

            foreach ($definition['variants'] as $position => $variantData) {
                $optionValues = $variantData['options'] ?? [];
                $signatureParts = [];
                $pairs = [];

                foreach ($groupModels as $groupIndex => $group) {
                    $selected = (string) ($optionValues[$groupIndex] ?? '');
                    $value = $group['values'][mb_strtolower($selected)] ?? null;

                    if ($value === null) {
                        throw new RuntimeException("Invalid option '{$selected}' for {$definition['slug']}.");
                    }

                    $pairs[] = [$group['model'], $value];
                    $signatureParts[] = $group['model']->id.':'.$value->id;
                }

                $variant = $product->variants()->create([
                    'name' => $variantData['name'] ?? (implode(' / ', $optionValues) ?: 'Default'),
                    'sku' => $variantData['sku'],
                    'price' => $variantData['price'],
                    'compare_at_price' => $variantData['compare_at_price'] ?? null,
                    'stock' => $variantData['stock'],
                    'is_active' => $variantData['is_active'] ?? true,
                    'option_signature' => implode('|', $signatureParts),
                    'position' => $position,
                ]);

                foreach ($pairs as [$group, $value]) {
                    DB::table('product_variant_options')->insert([
                        'product_variant_id' => $variant->id,
                        'product_option_group_id' => $group->id,
                        'product_option_value_id' => $value->id,
                    ]);
                }

                if ($variant->stock > 0) {
                    StockMovement::record($variant, (int) $variant->stock, 'initial', $adminId, 'Dev catalogue seed');
                }
            }
        }

        if ($product->images()->doesntExist()) {
            $pool = self::IMAGE_POOLS[$definition['image_pool'] ?? 'devices'];
            $count = ($definition['featured'] ?? false) ? 3 : 2;

            for ($i = 0; $i < $count; $i++) {
                $source = $pool[($index + $i * 2) % count($pool)];
                $stored = $this->storeImage($pipeline, "catalogue/products/{$product->id}", $source);

                ProductImage::query()->create([
                    'product_id' => $product->id,
                    'path' => $stored['path'],
                    'original_path' => $stored['original_path'],
                    'alt_text' => $definition['name'].($i === 0 ? ' product image' : ' alternate view '.($i + 1)),
                    'width' => $stored['width'],
                    'height' => $stored['height'],
                    'position' => $i,
                    'is_primary' => $i === 0,
                ]);
            }
        }
    }

    /**
     * @return array{path: string, original_path: string, width: int, height: int}
     */
    private function storeImage(ImagePipeline $pipeline, string $directory, string $filename): array
    {
        $path = public_path('images/storefront/'.$filename);

        if (! is_file($path)) {
            throw new RuntimeException("Missing seed image: {$filename}");
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException("Could not read seed image: {$filename}");
        }

        return $pipeline->storeContents($contents, $directory);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function products(): array
    {
        return [
            // Pod systems
            [
                'category' => 'pod-systems',
                'name' => 'Uwell Caliburn A3 Pod System',
                'slug' => 'uwell-caliburn-a3-pod-system',
                'brand' => 'Uwell',
                'short_description' => 'A slim, reliable pod kit with a crisp draw and USB-C charging.',
                'description' => "The Uwell Caliburn A3 is a pocket-friendly pod system built for everyday use. A 520mAh battery, adjustable airflow and leak-resistant pods make it an easy first device or a dependable daily carry.\n\nIncludes: device, 2 x 0.8Ω pods, USB-C cable and user manual.",
                'featured' => true,
                'image_pool' => 'devices',
                'attributes' => ['brand' => 'Uwell'],
                'option_groups' => [['name' => 'Colour', 'values' => ['Midnight Black', 'Ocean Blue', 'Ruby Red']]],
                'variants' => [
                    ['options' => ['Midnight Black'], 'sku' => 'VC-CAL-A3-BLK', 'price' => 3800, 'compare_at_price' => 4200, 'stock' => 18],
                    ['options' => ['Ocean Blue'], 'sku' => 'VC-CAL-A3-BLU', 'price' => 3800, 'compare_at_price' => 4200, 'stock' => 12],
                    ['options' => ['Ruby Red'], 'sku' => 'VC-CAL-A3-RED', 'price' => 3800, 'compare_at_price' => 4200, 'stock' => 7],
                ],
            ],
            [
                'category' => 'pod-systems',
                'name' => 'Vaporesso XROS 4 Pod System',
                'slug' => 'vaporesso-xros-4-pod-system',
                'brand' => 'Vaporesso',
                'short_description' => 'A refined pod kit with adjustable airflow, 1000mAh battery and fast charging.',
                'description' => "Vaporesso XROS 4 pairs a 1000mAh battery with COREX heating tech and a clear 0.4-inch display. Adjustable airflow lets you move from a tight MTL draw to a looser RDL vape.\n\nIncludes: device, 0.6Ω and 1.0Ω pods, USB-C cable and lanyard.",
                'featured' => true,
                'image_pool' => 'devices',
                'attributes' => ['brand' => 'Vaporesso'],
                'option_groups' => [
                    ['name' => 'Colour', 'values' => ['Midnight Black', 'Ice Silver', 'Forest Green']],
                    ['name' => 'Bundle', 'values' => ['Device only', 'Device + 4 pods']],
                ],
                'variants' => [
                    ['options' => ['Midnight Black', 'Device only'], 'sku' => 'VC-XROS4-BLK', 'price' => 4200, 'compare_at_price' => 4700, 'stock' => 15],
                    ['options' => ['Midnight Black', 'Device + 4 pods'], 'sku' => 'VC-XROS4-BLK-BND', 'price' => 5400, 'compare_at_price' => 5900, 'stock' => 8],
                    ['options' => ['Ice Silver', 'Device only'], 'sku' => 'VC-XROS4-SLV', 'price' => 4200, 'compare_at_price' => 4700, 'stock' => 11],
                    ['options' => ['Ice Silver', 'Device + 4 pods'], 'sku' => 'VC-XROS4-SLV-BND', 'price' => 5400, 'compare_at_price' => 5900, 'stock' => 5],
                    ['options' => ['Forest Green', 'Device only'], 'sku' => 'VC-XROS4-GRN', 'price' => 4200, 'compare_at_price' => 4700, 'stock' => 0],
                    ['options' => ['Forest Green', 'Device + 4 pods'], 'sku' => 'VC-XROS4-GRN-BND', 'price' => 5400, 'compare_at_price' => 5900, 'stock' => 4],
                ],
            ],
            [
                'category' => 'pod-systems',
                'name' => 'OXVA Xlim Pro 2 Pod Kit',
                'slug' => 'oxva-xlim-pro-2-pod-kit',
                'brand' => 'OXVA',
                'short_description' => 'A hard-working pod kit with a 1300mAh battery and vivid display.',
                'description' => "The OXVA Xlim Pro 2 delivers up to 30W in a compact body. A 1300mAh battery, fast charging and compatibility with the full Xlim pod range make it a versatile everyday pick.\n\nIncludes: device, 2 pods, USB-C cable and user manual.",
                'image_pool' => 'devices',
                'attributes' => ['brand' => 'OXVA'],
                'option_groups' => [['name' => 'Colour', 'values' => ['Dark Grey', 'Navy Blue']]],
                'variants' => [
                    ['options' => ['Dark Grey'], 'sku' => 'VC-XLIM2-GRY', 'price' => 4500, 'stock' => 9],
                    ['options' => ['Navy Blue'], 'sku' => 'VC-XLIM2-NVY', 'price' => 4500, 'stock' => 0],
                ],
            ],
            [
                'category' => 'pod-systems',
                'name' => 'GeekVape Sonder Q2 Pod Kit',
                'slug' => 'geekvape-sonder-q2-pod-kit',
                'brand' => 'GeekVape',
                'short_description' => 'Simple, lightweight pod kit with a 1000mAh battery and leak-proof pods.',
                'description' => "A no-fuss pod kit with a pen-style body, adjustable airflow and reliable leak-proof pods. Great for new vapers or a spare device.\n\nIncludes: device, 0.8Ω pod and USB-C cable.",
                'image_pool' => 'devices',
                'attributes' => ['brand' => 'GeekVape'],
                'option_groups' => [['name' => 'Colour', 'values' => ['Black', 'White', 'Pastel Pink']]],
                'variants' => [
                    ['options' => ['Black'], 'sku' => 'VC-SONDER2-BLK', 'price' => 2200, 'stock' => 25],
                    ['options' => ['White'], 'sku' => 'VC-SONDER2-WHT', 'price' => 2200, 'stock' => 16],
                    ['options' => ['Pastel Pink'], 'sku' => 'VC-SONDER2-PNK', 'price' => 2200, 'stock' => 13],
                ],
            ],
            [
                'category' => 'pod-systems',
                'name' => 'SMOK Novo 5 Pod Kit',
                'slug' => 'smok-novo-5-pod-kit',
                'brand' => 'SMOK',
                'short_description' => 'A compact draw-activated pod kit with adjustable power and mesh pods.',
                'description' => "The SMOK Novo 5 is a compact, draw-activated pod system with a 900mAh battery, adjustable wattage and magnetic pods. The 0.7Ω mesh pod delivers strong flavour from the first puff.\n\nIncludes: device, 2 pods and USB-C cable.",
                'image_pool' => 'devices',
                'attributes' => ['brand' => 'SMOK'],
                'option_groups' => [['name' => 'Colour', 'values' => ['Black', 'Red', 'Gold']]],
                'variants' => [
                    ['options' => ['Black'], 'sku' => 'VC-NOVO5-BLK', 'price' => 3200, 'compare_at_price' => 3600, 'stock' => 10],
                    ['options' => ['Red'], 'sku' => 'VC-NOVO5-RED', 'price' => 3200, 'compare_at_price' => 3600, 'stock' => 6],
                    ['options' => ['Gold'], 'sku' => 'VC-NOVO5-GLD', 'price' => 3200, 'compare_at_price' => 3600, 'stock' => 4, 'is_active' => false],
                ],
            ],
            [
                'category' => 'pod-systems',
                'name' => 'VooPoo Argus Pod SE Kit',
                'slug' => 'voopoo-argus-pod-se-kit',
                'brand' => 'VooPoo',
                'short_description' => 'Rugged leather-accented pod kit with a 800mAh battery and 2ml pods.',
                'description' => "The VooPoo Argus Pod SE combines a leather-style finish with a zinc alloy frame for a sturdy pocket kit. Adjustable airflow and 0.7Ω/1.2Ω pods cover both MTL and RDL vaping.\n\nIncludes: device, 2 pods, lanyard and USB-C cable.",
                'image_pool' => 'devices',
                'attributes' => ['brand' => 'VooPoo'],
                'option_groups' => [['name' => 'Colour', 'values' => ['Space Grey', 'Denim Blue']]],
                'variants' => [
                    ['options' => ['Space Grey'], 'sku' => 'VC-ARGUSSE-GRY', 'price' => 2900, 'stock' => 14],
                    ['options' => ['Denim Blue'], 'sku' => 'VC-ARGUSSE-BLU', 'price' => 2900, 'stock' => 11],
                ],
            ],

            // Pens & starter kits
            [
                'category' => 'pens-starter-kits',
                'name' => 'Innokin Endura T22 Pro Starter Kit',
                'slug' => 'innokin-endura-t22-pro-starter-kit',
                'brand' => 'Innokin',
                'short_description' => 'A simple mouth-to-lung pen kit built for new vapers.',
                'description' => "The Endura T22 Pro is designed to make switching simple: one button, a clear tank and long-lasting coils. A 3000mAh battery keeps the kit going all day.\n\nIncludes: battery, T22 Pro tank, 2 coils, USB-C cable and spare parts.",
                'image_pool' => 'devices',
                'attributes' => ['brand' => 'Innokin'],
                'option_groups' => [['name' => 'Colour', 'values' => ['Midnight Blue', 'Stainless Steel']]],
                'variants' => [
                    ['options' => ['Midnight Blue'], 'sku' => 'VC-T22PRO-BLU', 'price' => 3700, 'stock' => 8],
                    ['options' => ['Stainless Steel'], 'sku' => 'VC-T22PRO-SS', 'price' => 3700, 'stock' => 5],
                ],
            ],
            [
                'category' => 'pens-starter-kits',
                'name' => 'Vaporesso GEN PT80 S Starter Kit',
                'slug' => 'vaporesso-gen-pt80-s-starter-kit',
                'brand' => 'Vaporesso',
                'short_description' => 'An 80W sub-ohm kit with a 3000mAh battery and 5ml tank.',
                'description' => "A compact 80W kit with a 3000mAh battery, bright display and 5ml top-fill tank. Adjustable wattage and mesh GTX coils give rich flavour and cloud production.\n\nIncludes: mod, tank, 2 coils, spare glass, USB-C cable and manual.",
                'featured' => true,
                'image_pool' => 'devices',
                'attributes' => ['brand' => 'Vaporesso'],
                'option_groups' => [['name' => 'Colour', 'values' => ['Black', 'Silver']]],
                'variants' => [
                    ['options' => ['Black'], 'sku' => 'VC-GENPT80-BLK', 'price' => 5500, 'compare_at_price' => 6100, 'stock' => 7],
                    ['options' => ['Silver'], 'sku' => 'VC-GENPT80-SLV', 'price' => 5500, 'compare_at_price' => 6100, 'stock' => 4],
                ],
            ],
            [
                'category' => 'pens-starter-kits',
                'name' => 'Vape Circuit Everyday Starter Bundle',
                'slug' => 'vape-circuit-everyday-starter-bundle',
                'brand' => 'Vape Circuit',
                'short_description' => 'A ready-to-go kit pairing a pod device with two house salt e-liquids.',
                'description' => "Not sure where to start? Our Everyday Bundle pairs a reliable pod kit with two 10ml house nic salts so you can try a fruit and a menthol straight away.\n\nChoose the Caliburn A3 or XROS 4 kit; each bundle includes the device, replacement pods and two 20mg e-liquids.",
                'featured' => true,
                'image_pool' => 'devices',
                'attributes' => ['brand' => 'Vape Circuit'],
                'option_groups' => [['name' => 'Kit', 'values' => ['Caliburn A3 + 2 salts', 'XROS 4 + 2 salts']]],
                'variants' => [
                    ['options' => ['Caliburn A3 + 2 salts'], 'sku' => 'VC-BUNDLE-CALIBURN', 'price' => 6500, 'compare_at_price' => 7200, 'stock' => 10],
                    ['options' => ['XROS 4 + 2 salts'], 'sku' => 'VC-BUNDLE-XROS4', 'price' => 7200, 'compare_at_price' => 7900, 'stock' => 6],
                ],
            ],
            [
                'category' => 'pens-starter-kits',
                'name' => 'Uwell Whirl T1 Pen Kit',
                'slug' => 'uwell-whirl-t1-pen-kit',
                'brand' => 'Uwell',
                'short_description' => 'A pen-style mouth-to-lung kit with adjustable airflow and a 1300mAh battery.',
                'description' => "The Whirl T1 is a slim pen kit with a 1300mAh battery and a 2ml refillable tank. Adjustable airflow and 1.2Ω coils deliver a cigarette-like draw.\n\nIncludes: device, tank, 2 coils, USB-C cable and user manual.",
                'image_pool' => 'devices',
                'attributes' => ['brand' => 'Uwell'],
                'option_groups' => [['name' => 'Colour', 'values' => ['Gunmetal', 'Blue']]],
                'variants' => [
                    ['options' => ['Gunmetal'], 'sku' => 'VC-WHIRLT1-GUN', 'price' => 3400, 'stock' => 9],
                    ['options' => ['Blue'], 'sku' => 'VC-WHIRLT1-BLU', 'price' => 3400, 'stock' => 6],
                ],
            ],

            // Nic salts
            [
                'category' => 'nic-salts',
                'name' => 'Nasty Salt Watermelon Ice 10ml',
                'slug' => 'nasty-salt-watermelon-ice-10ml',
                'brand' => 'Nasty Juice',
                'short_description' => 'Juicy watermelon with a cool menthol finish in a smooth nic salt blend.',
                'description' => "A sweet, ripe watermelon base chilled with a crisp menthol exhale. The 50/50 nic salt blend is smooth on the throat and works best in pod systems and low-wattage tanks.\n\n10ml bottle.",
                'image_pool' => 'e-liquids',
                'attributes' => ['brand' => 'Nasty Juice', 'flavour' => 'Watermelon Ice'],
                'option_groups' => [['name' => 'Strength', 'values' => ['20mg', '30mg']]],
                'variants' => [
                    ['options' => ['20mg'], 'sku' => 'VC-NS-WATICE-20', 'price' => 900, 'stock' => 30],
                    ['options' => ['30mg'], 'sku' => 'VC-NS-WATICE-30', 'price' => 900, 'stock' => 18],
                ],
            ],
            [
                'category' => 'nic-salts',
                'name' => 'Vampire Vape Heisenberg Salt 10ml',
                'slug' => 'vampire-vape-heisenberg-salt-10ml',
                'brand' => 'Vampire Vape',
                'short_description' => 'A fruity berry and menthol blend that needs no introduction.',
                'description' => "Heisenberg is a punchy mix of mixed berries, anise and menthol. This nic salt version delivers the same colour-changing character with a smooth throat hit.\n\n10ml bottle, 50/50 PG/VG.",
                'image_pool' => 'e-liquids',
                'attributes' => ['brand' => 'Vampire Vape', 'flavour' => 'Mixed Berry Menthol'],
                'option_groups' => [['name' => 'Strength', 'values' => ['10mg', '20mg']]],
                'variants' => [
                    ['options' => ['10mg'], 'sku' => 'VC-NS-HEIS-10', 'price' => 850, 'stock' => 22],
                    ['options' => ['20mg'], 'sku' => 'VC-NS-HEIS-20', 'price' => 850, 'stock' => 27],
                ],
            ],
            [
                'category' => 'nic-salts',
                'name' => 'Dinner Lady Lemon Tart Salt 10ml',
                'slug' => 'dinner-lady-lemon-tart-salt-10ml',
                'brand' => 'Dinner Lady',
                'short_description' => 'Tangy lemon curd in a buttery pastry base.',
                'description' => "Award-winning Lemon Tart in a nicotine salt blend: bright lemon curd, a biscuit pastry base and a smooth finish. An all-day dessert vape for pod devices.\n\n10ml bottle, 50/50 PG/VG.",
                'image_pool' => 'e-liquids',
                'attributes' => ['brand' => 'Dinner Lady', 'flavour' => 'Lemon Tart'],
                'option_groups' => [['name' => 'Strength', 'values' => ['20mg', '30mg']]],
                'variants' => [
                    ['options' => ['20mg'], 'sku' => 'VC-NS-LEM-20', 'price' => 950, 'stock' => 20],
                    ['options' => ['30mg'], 'sku' => 'VC-NS-LEM-30', 'price' => 950, 'stock' => 12],
                ],
            ],
            [
                'category' => 'nic-salts',
                'name' => 'Element NS20 Strawberry Whip 10ml',
                'slug' => 'element-ns20-strawberry-whip-10ml',
                'brand' => 'Element',
                'short_description' => 'Strawberries folded into whipped cream for a soft dessert vape.',
                'description' => "Element NS20 Strawberry Whip blends sweet strawberries with a light whipped cream finish. A smooth nic salt for low-wattage setups.\n\n10ml bottle, 50/50 PG/VG.",
                'image_pool' => 'e-liquids',
                'attributes' => ['brand' => 'Element', 'flavour' => 'Strawberry Whip'],
                'option_groups' => [['name' => 'Strength', 'values' => ['10mg', '20mg']]],
                'variants' => [
                    ['options' => ['10mg'], 'sku' => 'VC-NS-STRAW-10', 'price' => 1000, 'stock' => 16],
                    ['options' => ['20mg'], 'sku' => 'VC-NS-STRAW-20', 'price' => 1000, 'stock' => 19],
                ],
            ],
            [
                'category' => 'nic-salts',
                'name' => 'Riot S:ALT Tropical Fury 10ml',
                'slug' => 'riot-salt-tropical-fury-10ml',
                'brand' => 'Riot Squad',
                'short_description' => 'A bold tropical fruit mix with a hint of cooling.',
                'description' => "Tropical Fury brings mango, pineapple and passionfruit together with a light cool exhale. Nic salt blend for a smooth hit at 20mg.\n\n10ml bottle, 50/50 PG/VG.",
                'image_pool' => 'e-liquids',
                'attributes' => ['brand' => 'Riot Squad', 'flavour' => 'Tropical Fruit'],
                'option_groups' => [['name' => 'Strength', 'values' => ['20mg']]],
                'variants' => [
                    ['options' => ['20mg'], 'sku' => 'VC-NS-TROPFURY-20', 'price' => 900, 'stock' => 21],
                ],
            ],
            [
                'category' => 'nic-salts',
                'name' => 'IVG Salt Blue Raspberry 10ml',
                'slug' => 'ivg-salt-blue-raspberry-10ml',
                'brand' => 'IVG',
                'short_description' => 'Sweet blue raspberry candy flavour in a smooth salt blend.',
                'description' => "A nostalgic blue raspberry candy profile with a tart edge and sweet finish. An easy all-dayer for pod kits.\n\n10ml bottle, 50/50 PG/VG.",
                'image_pool' => 'e-liquids',
                'attributes' => ['brand' => 'IVG', 'flavour' => 'Blue Raspberry'],
                'option_groups' => [['name' => 'Strength', 'values' => ['20mg']]],
                'variants' => [
                    ['options' => ['20mg'], 'sku' => 'VC-NS-BLUERASP-20', 'price' => 800, 'stock' => 35],
                ],
            ],
            [
                'category' => 'nic-salts',
                'name' => 'Vape Circuit House Salt Mango 10ml',
                'slug' => 'vape-circuit-house-salt-mango-10ml',
                'brand' => 'Vape Circuit',
                'short_description' => 'Our house mango salt: ripe, sweet and easy on the throat.',
                'description' => "Our in-house mango nic salt is a straightforward ripe mango blend with a clean finish. Mixed for pod devices and low-wattage tanks.\n\n10ml bottle, 50/50 PG/VG. Made in small batches for our Westlands shelf.",
                'featured' => true,
                'image_pool' => 'e-liquids',
                'attributes' => ['brand' => 'Vape Circuit', 'flavour' => 'Mango'],
                'option_groups' => [['name' => 'Strength', 'values' => ['20mg', '30mg']]],
                'variants' => [
                    ['options' => ['20mg'], 'sku' => 'VC-NS-MANGO-20', 'price' => 750, 'compare_at_price' => 850, 'stock' => 40],
                    ['options' => ['30mg'], 'sku' => 'VC-NS-MANGO-30', 'price' => 750, 'compare_at_price' => 850, 'stock' => 28],
                ],
            ],
            [
                'category' => 'nic-salts',
                'name' => 'Naked 100 Salt Lava Flow 10ml',
                'slug' => 'naked-100-salt-lava-flow-10ml',
                'brand' => 'Naked 100',
                'short_description' => 'Pineapple, strawberry and coconut in a smooth salt blend.',
                'description' => "Lava Flow combines juicy pineapple, sweet strawberry and creamy coconut. A tropical classic now available in a smooth nic salt blend.\n\n10ml bottle, 50/50 PG/VG.",
                'image_pool' => 'e-liquids',
                'attributes' => ['brand' => 'Naked 100', 'flavour' => 'Pineapple Strawberry Coconut'],
                'option_groups' => [['name' => 'Strength', 'values' => ['35mg', '50mg']]],
                'variants' => [
                    ['options' => ['35mg'], 'sku' => 'VC-NS-LAVA-35', 'price' => 1100, 'stock' => 12],
                    ['options' => ['50mg'], 'sku' => 'VC-NS-LAVA-50', 'price' => 1100, 'stock' => 8],
                ],
            ],

            // Freebase
            [
                'category' => 'freebase',
                'name' => 'Nasty Juice Slow Blow 60ml',
                'slug' => 'nasty-juice-slow-blow-60ml',
                'brand' => 'Nasty Juice',
                'short_description' => 'Pineapple and lime with a cool, refreshing finish.',
                'description' => "Slow Blow pairs sweet pineapple with sharp lime and a cooling exhale. A 70/30 blend made for sub-ohm tanks and cloud-friendly pod kits.\n\n60ml shortfill bottle (50ml e-liquid, room for a 10ml nic shot).",
                'image_pool' => 'e-liquids',
                'attributes' => ['brand' => 'Nasty Juice', 'flavour' => 'Pineapple Lime'],
                'option_groups' => [['name' => 'Strength', 'values' => ['0mg', '3mg', '6mg']]],
                'variants' => [
                    ['options' => ['0mg'], 'sku' => 'VC-FB-SLOW-0', 'price' => 1400, 'stock' => 18],
                    ['options' => ['3mg'], 'sku' => 'VC-FB-SLOW-3', 'price' => 1400, 'stock' => 25],
                    ['options' => ['6mg'], 'sku' => 'VC-FB-SLOW-6', 'price' => 1400, 'stock' => 10],
                ],
            ],
            [
                'category' => 'freebase',
                'name' => 'Vapetasia Killer Kustard 100ml',
                'slug' => 'vapetasia-killer-kustard-100ml',
                'brand' => 'Vapetasia',
                'short_description' => 'Rich vanilla custard with a smooth, creamy exhale.',
                'description' => "A dessert staple: thick vanilla custard with caramel depth and a smooth finish. Best in a sub-ohm tank between 40 and 60W.\n\n100ml bottle, 70/30 VG/PG.",
                'image_pool' => 'e-liquids',
                'attributes' => ['brand' => 'Vapetasia', 'flavour' => 'Vanilla Custard'],
                'option_groups' => [['name' => 'Strength', 'values' => ['3mg', '6mg']]],
                'variants' => [
                    ['options' => ['3mg'], 'sku' => 'VC-FB-KUST-3', 'price' => 1800, 'stock' => 14],
                    ['options' => ['6mg'], 'sku' => 'VC-FB-KUST-6', 'price' => 1800, 'stock' => 9],
                ],
            ],
            [
                'category' => 'freebase',
                'name' => 'Pachamama Fuji 60ml',
                'slug' => 'pachamama-fuji-60ml',
                'brand' => 'Pachamama',
                'short_description' => 'Apple, strawberry and nectarine in a bright fruit blend.',
                'description' => "Fuji is a crisp apple and strawberry mix layered with ripe nectarine. Balanced sweetness makes it an easy fruit all-dayer.\n\n60ml bottle, 70/30 VG/PG.",
                'image_pool' => 'e-liquids',
                'attributes' => ['brand' => 'Pachamama', 'flavour' => 'Apple Strawberry Nectarine'],
                'option_groups' => [['name' => 'Strength', 'values' => ['0mg', '3mg', '6mg']]],
                'variants' => [
                    ['options' => ['0mg'], 'sku' => 'VC-FB-FUJI-0', 'price' => 1500, 'stock' => 16],
                    ['options' => ['3mg'], 'sku' => 'VC-FB-FUJI-3', 'price' => 1500, 'stock' => 20],
                    ['options' => ['6mg'], 'sku' => 'VC-FB-FUJI-6', 'price' => 1500, 'stock' => 0],
                ],
            ],
            [
                'category' => 'freebase',
                'name' => 'Vape Circuit House Menthol 60ml',
                'slug' => 'vape-circuit-house-menthol-60ml',
                'brand' => 'Vape Circuit',
                'short_description' => 'A clean, icy menthol blend for a sharp and simple vape.',
                'description' => "Our house menthol is a straight-up icy hit with a light mint sweetness. Refreshing on its own or a good mixer when you want extra cooling.\n\n60ml bottle, 70/30 VG/PG.",
                'image_pool' => 'e-liquids',
                'attributes' => ['brand' => 'Vape Circuit', 'flavour' => 'Menthol'],
                'option_groups' => [['name' => 'Strength', 'values' => ['6mg', '12mg']]],
                'variants' => [
                    ['options' => ['6mg'], 'sku' => 'VC-FB-MENT-6', 'price' => 1200, 'compare_at_price' => 1400, 'stock' => 22],
                    ['options' => ['12mg'], 'sku' => 'VC-FB-MENT-12', 'price' => 1200, 'compare_at_price' => 1400, 'stock' => 13],
                ],
            ],

            // Replacement pods
            [
                'category' => 'replacement-pods',
                'name' => 'Uwell Caliburn A3 Replacement Pods (4-pack)',
                'slug' => 'uwell-caliburn-a3-replacement-pods-4-pack',
                'brand' => 'Uwell',
                'short_description' => 'Genuine 0.8Ω replacement pods for the Caliburn A3, 4-pack.',
                'description' => "Four genuine Uwell Caliburn A3 pods with built-in 0.8Ω mesh coils. Leak-resistant top fill and a comfortable MTL draw.\n\nPack of 4 pods.",
                'image_pool' => 'pods-coils',
                'attributes' => ['brand' => 'Uwell'],
                'variants' => [
                    ['sku' => 'VC-POD-CALA3-4PK', 'price' => 1200, 'stock' => 40],
                ],
            ],
            [
                'category' => 'replacement-pods',
                'name' => 'Vaporesso XROS Replacement Pods (4-pack)',
                'slug' => 'vaporesso-xros-replacement-pods-4-pack',
                'brand' => 'Vaporesso',
                'short_description' => 'Genuine XROS pods with built-in mesh coils, 4-pack.',
                'description' => "Choose from 0.6Ω, 0.8Ω or 1.0Ω resistances. Each pod is top-fill, leak-resistant and compatible with the XROS range.\n\nPack of 4 pods.",
                'image_pool' => 'pods-coils',
                'attributes' => ['brand' => 'Vaporesso'],
                'option_groups' => [['name' => 'Resistance', 'values' => ['0.6 ohm', '0.8 ohm', '1.0 ohm']]],
                'variants' => [
                    ['options' => ['0.6 ohm'], 'sku' => 'VC-POD-XROS-06', 'price' => 1400, 'stock' => 24],
                    ['options' => ['0.8 ohm'], 'sku' => 'VC-POD-XROS-08', 'price' => 1400, 'stock' => 31],
                    ['options' => ['1.0 ohm'], 'sku' => 'VC-POD-XROS-10', 'price' => 1400, 'stock' => 17],
                ],
            ],
            [
                'category' => 'replacement-pods',
                'name' => 'OXVA Xlim Replacement Pods (3-pack)',
                'slug' => 'oxva-xlim-replacement-pods-3-pack',
                'brand' => 'OXVA',
                'short_description' => 'Genuine Xlim pods in 0.6Ω or 0.8Ω, 3-pack.',
                'description' => "OXVA Xlim replacement pods with built-in coils and top fill. Compatible with the Xlim and Xlim Pro ranges.\n\nPack of 3 pods.",
                'image_pool' => 'pods-coils',
                'attributes' => ['brand' => 'OXVA'],
                'option_groups' => [['name' => 'Resistance', 'values' => ['0.6 ohm', '0.8 ohm']]],
                'variants' => [
                    ['options' => ['0.6 ohm'], 'sku' => 'VC-POD-XLIM-06', 'price' => 1300, 'stock' => 20],
                    ['options' => ['0.8 ohm'], 'sku' => 'VC-POD-XLIM-08', 'price' => 1300, 'stock' => 15],
                ],
            ],
            [
                'category' => 'replacement-pods',
                'name' => 'GeekVape Sonder Q Replacement Pods (2-pack)',
                'slug' => 'geekvape-sonder-q-replacement-pods-2-pack',
                'brand' => 'GeekVape',
                'short_description' => 'Genuine 0.8Ω leak-proof replacement pods for the Sonder Q2, 2-pack.',
                'description' => "Two replacement pods for the GeekVape Sonder Q2 with built-in 0.8Ω coils and a simple top-fill port.\n\nPack of 2 pods.",
                'image_pool' => 'pods-coils',
                'attributes' => ['brand' => 'GeekVape'],
                'variants' => [
                    ['sku' => 'VC-POD-SONDER-2PK', 'price' => 700, 'stock' => 35],
                ],
            ],

            // Coils
            [
                'category' => 'coils',
                'name' => 'GeekVape Z Series Coils (5-pack)',
                'slug' => 'geekvape-z-series-coils-5-pack',
                'brand' => 'GeekVape',
                'short_description' => 'Mesh replacement coils for the GeekVape Z tank range, 5-pack.',
                'description' => "GeekVape Z Series mesh coils deliver strong flavour and cloud production. Available in 0.15Ω, 0.2Ω and 0.4Ω resistances.\n\nPack of 5 coils.",
                'image_pool' => 'pods-coils',
                'attributes' => ['brand' => 'GeekVape'],
                'option_groups' => [['name' => 'Resistance', 'values' => ['0.15 ohm', '0.2 ohm', '0.4 ohm']]],
                'variants' => [
                    ['options' => ['0.15 ohm'], 'sku' => 'VC-COIL-Z-015', 'price' => 1800, 'stock' => 12],
                    ['options' => ['0.2 ohm'], 'sku' => 'VC-COIL-Z-020', 'price' => 1800, 'stock' => 18],
                    ['options' => ['0.4 ohm'], 'sku' => 'VC-COIL-Z-040', 'price' => 1800, 'stock' => 0],
                ],
            ],
            [
                'category' => 'coils',
                'name' => 'Vaporesso GTX Coils (5-pack)',
                'slug' => 'vaporesso-gtx-coils-5-pack',
                'brand' => 'Vaporesso',
                'short_description' => 'GTX mesh coils for Vaporesso tanks and pod mods, 5-pack.',
                'description' => "Vaporesso GTX replacement coils with mesh heating for consistent flavour. Choose 0.3Ω for direct lung or 0.6Ω for a restricted lung hit.\n\nPack of 5 coils.",
                'image_pool' => 'pods-coils',
                'attributes' => ['brand' => 'Vaporesso'],
                'option_groups' => [['name' => 'Resistance', 'values' => ['0.3 ohm', '0.6 ohm']]],
                'variants' => [
                    ['options' => ['0.3 ohm'], 'sku' => 'VC-COIL-GTX-03', 'price' => 1650, 'compare_at_price' => 1850, 'stock' => 16],
                    ['options' => ['0.6 ohm'], 'sku' => 'VC-COIL-GTX-06', 'price' => 1650, 'compare_at_price' => 1850, 'stock' => 21],
                ],
            ],
            [
                'category' => 'coils',
                'name' => 'Uwell Crown IV Coils (4-pack)',
                'slug' => 'uwell-crown-iv-coils-4-pack',
                'brand' => 'Uwell',
                'short_description' => 'Replacement mesh coils for the Uwell Crown IV tank, 4-pack.',
                'description' => "Genuine Uwell Crown IV coils in 0.2Ω and 0.4Ω. Mesh construction for even heating and clean flavour.\n\nPack of 4 coils.",
                'image_pool' => 'pods-coils',
                'attributes' => ['brand' => 'Uwell'],
                'option_groups' => [['name' => 'Resistance', 'values' => ['0.2 ohm', '0.4 ohm']]],
                'variants' => [
                    ['options' => ['0.2 ohm'], 'sku' => 'VC-COIL-CROWN-02', 'price' => 1750, 'stock' => 14],
                    ['options' => ['0.4 ohm'], 'sku' => 'VC-COIL-CROWN-04', 'price' => 1750, 'stock' => 9],
                ],
            ],

            // Accessories
            [
                'category' => 'batteries-chargers',
                'name' => 'Molicel P28A 18650 Battery',
                'slug' => 'molicel-p28a-18650-battery',
                'brand' => 'Molicel',
                'short_description' => 'A high-drain 18650 cell rated at 35A continuous discharge.',
                'description' => "Genuine Molicel P28A 18650 battery with 2800mAh capacity and 35A continuous discharge. Sold with a protective case.\n\nAlways use an external charger and inspect wraps before use.",
                'image_pool' => 'accessories',
                'attributes' => ['brand' => 'Molicel'],
                'variants' => [
                    ['sku' => 'VC-ACC-MOLICEL-P28A', 'price' => 1100, 'stock' => 26],
                ],
            ],
            [
                'category' => 'batteries-chargers',
                'name' => 'XTAR VC2 Dual Charger',
                'slug' => 'xtar-vc2-dual-charger',
                'brand' => 'XTAR',
                'short_description' => 'Two-bay USB charger with a clear battery health display.',
                'description' => "Charge two 18650 or 21700 cells at once with independent charging channels and an LCD showing voltage and capacity. Powered by USB-C.\n\nIncludes USB-C cable.",
                'image_pool' => 'accessories',
                'attributes' => ['brand' => 'XTAR'],
                'variants' => [
                    ['sku' => 'VC-ACC-XTAR-VC2', 'price' => 2400, 'stock' => 8],
                ],
            ],
            [
                'category' => 'batteries-chargers',
                'name' => 'Vape Circuit USB-C Fast Charger 20W',
                'slug' => 'vape-circuit-usb-c-fast-charger-20w',
                'brand' => 'Vape Circuit',
                'short_description' => 'A compact 20W USB-C wall charger for pod kits and devices.',
                'description' => "A pocket-sized 20W USB-C charger that safely powers USB-C pod devices. Over-current and over-temperature protection built in.\n\nUK plug, 1m USB-C cable included.",
                'image_pool' => 'accessories',
                'attributes' => ['brand' => 'Vape Circuit'],
                'variants' => [
                    ['sku' => 'VC-ACC-CHARGER-20W', 'price' => 950, 'stock' => 30],
                ],
            ],
            [
                'category' => 'cases-storage',
                'name' => 'Vape Circuit Silicone Sleeve',
                'slug' => 'vape-circuit-silicone-sleeve',
                'brand' => 'Vape Circuit',
                'short_description' => 'A soft-touch silicone sleeve to protect your device from knocks.',
                'description' => "A grippy silicone sleeve that guards your device against scratches and drops. Cut-outs keep charging and airflow clear.\n\nFits most pen-style and compact pod devices.",
                'image_pool' => 'accessories',
                'attributes' => ['brand' => 'Vape Circuit'],
                'option_groups' => [['name' => 'Colour', 'values' => ['Black', 'Sand', 'Sage']]],
                'variants' => [
                    ['options' => ['Black'], 'sku' => 'VC-ACC-SLEEVE-BLK', 'price' => 600, 'stock' => 24],
                    ['options' => ['Sand'], 'sku' => 'VC-ACC-SLEEVE-SND', 'price' => 600, 'stock' => 18],
                    ['options' => ['Sage'], 'sku' => 'VC-ACC-SLEEVE-SGE', 'price' => 600, 'stock' => 12],
                ],
            ],
            [
                'category' => 'cases-storage',
                'name' => 'Vape Circuit Pod Lanyard',
                'slug' => 'vape-circuit-pod-lanyard',
                'brand' => 'Vape Circuit',
                'short_description' => 'A comfortable neck lanyard with a quick-release pod clip.',
                'description' => "Keep your pod close with an adjustable nylon lanyard and secure quick-release clip. Fits most compact pod kits.\n\nOne size, adjustable.",
                'image_pool' => 'accessories',
                'attributes' => ['brand' => 'Vape Circuit'],
                'option_groups' => [['name' => 'Colour', 'values' => ['Black', 'Navy']]],
                'variants' => [
                    ['options' => ['Black'], 'sku' => 'VC-ACC-LANYARD-BLK', 'price' => 500, 'stock' => 32],
                    ['options' => ['Navy'], 'sku' => 'VC-ACC-LANYARD-NVY', 'price' => 500, 'stock' => 21],
                ],
            ],
            [
                'category' => 'cases-storage',
                'name' => 'Vape Circuit Hard Travel Case',
                'slug' => 'vape-circuit-hard-travel-case',
                'brand' => 'Vape Circuit',
                'short_description' => 'A zip-around hard case with room for a device, pods and e-liquids.',
                'description' => "A compact semi-hard shell case with elastic straps and a mesh pocket for pods, coils and a 10ml bottle. Zip closure and carabiner included.\n\nDimensions: 15 x 9 x 5 cm.",
                'featured' => true,
                'image_pool' => 'accessories',
                'attributes' => ['brand' => 'Vape Circuit'],
                'variants' => [
                    ['sku' => 'VC-ACC-CASE-HARD', 'price' => 1600, 'compare_at_price' => 1900, 'stock' => 11],
                ],
            ],

            // Drafts
            [
                'category' => 'pod-systems',
                'name' => 'Uwell Caliburn G3 Pro (Draft)',
                'slug' => 'uwell-caliburn-g3-pro-draft',
                'brand' => 'Uwell',
                'short_description' => 'Coming soon — a draft product used to test admin preview and storefront hiding.',
                'description' => "Draft product for testing that unpublished products stay hidden from the storefront, search and sitemap while remaining visible in the admin catalogue.\n\nPricing and final copy to be confirmed.",
                'status' => Product::STATUS_DRAFT,
                'image_pool' => 'devices',
                'attributes' => ['brand' => 'Uwell'],
                'option_groups' => [['name' => 'Colour', 'values' => ['Black', 'Sky Blue']]],
                'variants' => [
                    ['options' => ['Black'], 'sku' => 'VC-CALG3PRO-DRAFT-BLK', 'price' => 4900, 'stock' => 10],
                    ['options' => ['Sky Blue'], 'sku' => 'VC-CALG3PRO-DRAFT-BLU', 'price' => 4900, 'stock' => 8],
                ],
            ],
            [
                'category' => 'pens-starter-kits',
                'name' => 'Vaporesso Luxe XR Max (Draft)',
                'slug' => 'vaporesso-luxe-xr-max-draft',
                'brand' => 'Vaporesso',
                'short_description' => 'Coming soon — a draft product used to test admin preview and storefront hiding.',
                'description' => "Draft product for testing that unpublished products stay hidden from the storefront, search and sitemap while remaining visible in the admin catalogue.\n\nPricing and final copy to be confirmed.",
                'status' => Product::STATUS_DRAFT,
                'image_pool' => 'devices',
                'attributes' => ['brand' => 'Vaporesso'],
                'variants' => [
                    ['sku' => 'VC-LUXEXRMAX-DRAFT', 'price' => 6200, 'stock' => 5],
                ],
            ],
        ];
    }
}
