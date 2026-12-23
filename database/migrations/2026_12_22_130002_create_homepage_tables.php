<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('homepage_sections', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->string('title')->nullable();
            $table->string('subtitle')->nullable();
            $table->text('body')->nullable();
            $table->string('image_path')->nullable();
            $table->string('image_original_path')->nullable();
            $table->string('image_alt')->nullable();
            $table->string('cta_label')->nullable();
            $table->string('cta_href')->nullable();
            $table->json('settings')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('homepage_section_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('homepage_section_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title')->nullable();
            $table->string('subtitle')->nullable();
            $table->text('body')->nullable();
            $table->string('href')->nullable();
            $table->string('image_path')->nullable();
            $table->string('image_original_path')->nullable();
            $table->string('image_alt')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['homepage_section_id', 'is_active', 'sort_order']);
        });

        $now = now();

        $sections = [
            [
                'type' => 'hero',
                'title' => 'Find your next everyday vape.',
                'subtitle' => 'Nairobi · Adults 18+',
                'body' => 'Less noise. More flavour. A short shelf of devices and e-liquids we actually rate — no account needed.',
                'image_path' => '/images/storefront/by-woman1.jpg',
                'image_alt' => 'A customer enjoying a vape outdoors',
                'cta_label' => 'Shop now',
                'cta_href' => '#shop',
                'settings' => json_encode([
                    'secondary_label' => 'Our story',
                    'secondary_href' => '#about',
                    'note' => 'Guest checkout · No account needed',
                ]),
                'sort_order' => 1,
            ],
            [
                'type' => 'trust_strip',
                'title' => 'Why shop with Vape Circuit',
                'subtitle' => 'Devices · E-liquids · Coils · Accessories · Help',
                'body' => null,
                'image_path' => null,
                'image_alt' => null,
                'cta_label' => null,
                'cta_href' => null,
                'settings' => null,
                'sort_order' => 2,
            ],
            [
                'type' => 'featured_categories',
                'title' => 'Start where you are.',
                'subtitle' => 'New to it, or just tired of guessing? Pick a lane — we’ll keep the choices clear.',
                'body' => null,
                'image_path' => null,
                'image_alt' => null,
                'cta_label' => 'Browse the shop',
                'cta_href' => '/shop',
                'settings' => null,
                'sort_order' => 3,
            ],
            [
                'type' => 'featured_products',
                'title' => 'Fresh on the shelf',
                'subtitle' => 'A taste of what’s coming — the first shelf lands soon.',
                'body' => null,
                'image_path' => null,
                'image_alt' => null,
                'cta_label' => 'Shop more',
                'cta_href' => '/shop',
                'settings' => json_encode(['limit' => 4]),
                'sort_order' => 4,
            ],
            [
                'type' => 'promotion',
                'title' => 'A Nairobi shop, not a mega-store.',
                'subtitle' => 'The shop',
                'body' => 'We opened Vape Circuit to make the choice simpler: fewer products, better answers, no pressure. Drop by the shelf in Westlands, Nairobi, or message us and we’ll point you to the right thing.',
                'image_path' => '/images/storefront/by-woman1.jpg',
                'image_alt' => 'A customer enjoying a vape outdoors',
                'cta_label' => 'Contact us',
                'cta_href' => '/contact',
                'settings' => json_encode(['highlight' => 'Guest checkout, always. No account needed to order.']),
                'sort_order' => 5,
            ],
            [
                'type' => 'rich_text',
                'title' => 'What we keep on the shelf',
                'subtitle' => 'A short shelf, on purpose — we only list what we’d recommend ourselves.',
                'body' => "We keep **devices**, **e-liquids**, **starter kits**, **pods & coils** and **accessories** — nothing more than we can stand behind.\n\nQuestions before you order? [Talk to a real person](/contact).",
                'image_path' => null,
                'image_alt' => null,
                'cta_label' => null,
                'cta_href' => null,
                'settings' => null,
                'sort_order' => 6,
            ],
        ];

        $ids = [];

        foreach ($sections as $section) {
            $ids[$section['type']] = DB::table('homepage_sections')->insertGetId([
                ...$section,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $trustItems = [
            ['title' => 'Guest checkout', 'body' => 'No account needed to order.', 'sort_order' => 1],
            ['title' => 'Nairobi delivery', 'body' => 'Fast local delivery or collect in store.', 'sort_order' => 2],
            ['title' => 'Pickup available', 'body' => 'Choose store pickup at checkout.', 'sort_order' => 3],
            ['title' => 'Real help', 'body' => 'A real person, not a chatbot.', 'sort_order' => 4],
        ];

        foreach ($trustItems as $item) {
            DB::table('homepage_section_items')->insert([
                'homepage_section_id' => $ids['trust_strip'],
                'title' => $item['title'],
                'subtitle' => $item['body'],
                'sort_order' => $item['sort_order'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $categoryItems = [
            ['title' => 'Devices', 'subtitle' => 'Pods and pens that fit a pocket and a routine.', 'href' => '/shop', 'image_path' => '/images/storefront/by-rda.jpg', 'image_alt' => 'Rebuildable atomizer close-up', 'sort_order' => 1],
            ['title' => 'E-liquids', 'subtitle' => 'Fruit, menthol, tobacco — a tight, tested edit.', 'href' => '/shop', 'image_path' => '/images/storefront/by-monkey.jpg', 'image_alt' => 'A row of e-liquid bottles', 'sort_order' => 2],
            ['title' => 'Starter kits', 'subtitle' => 'Everything for the first week, in one box.', 'href' => '/shop', 'image_path' => '/images/storefront/cc0-3.jpg', 'image_alt' => 'Starter kit case with vape gear', 'sort_order' => 3],
        ];

        foreach ($categoryItems as $item) {
            DB::table('homepage_section_items')->insert([
                'homepage_section_id' => $ids['featured_categories'],
                ...$item,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('homepage_section_items');
        Schema::dropIfExists('homepage_sections');
    }
};
