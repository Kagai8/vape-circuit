<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\HomepageSection;
use App\Models\HomepageSectionItem;
use App\Models\Page;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ContentCmsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Storage::fake('public');

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function pagePayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'About Vape Circuit',
            'slug' => 'about-us',
            'summary' => 'Who we are and how we choose our shelf.',
            'body' => "## Our promise\n\nWe keep a **short shelf** and a [safe link](https://example.com).\n",
            'meta_title' => 'About Vape Circuit',
            'meta_description' => 'Learn how we pick our shelf.',
            'is_published' => true,
            'published_at' => null,
            'show_in_header' => false,
            'show_in_footer' => false,
        ], $overrides);
    }

    public function test_admin_creates_a_page_and_markdown_is_sanitized_before_rendering(): void
    {
        $body = "## Our promise\n\nWe keep a **short shelf** and a [safe link](https://example.com).\n\n"
            ."<script>alert('xss')</script>\n\n"
            ."<img src=x onerror=\"alert(2)\">\n\n"
            .'[bad link](javascript:alert(3))'."\n";

        $response = $this->actingAs($this->admin)->post('/admin/content/pages', $this->pagePayload([
            'body' => $body,
        ]));

        $page = Page::query()->where('slug', 'about-us')->firstOrFail();

        $response->assertRedirect("/admin/content/pages/{$page->id}/edit")->assertSessionHasNoErrors();
        $this->assertSame('/pages/about-us', $page->urlPath());

        $show = $this->get('/pages/about-us');
        $show->assertOk()->assertInertia(fn (Assert $component) => $component
            ->component('PageShow')
            ->where('page.title', 'About Vape Circuit')
            ->where('page.summary', 'Who we are and how we choose our shelf.')
            ->where('seo.title', 'About Vape Circuit')
            ->where('seo.description', 'Learn how we pick our shelf.')
            ->where('seo.canonical', url('/pages/about-us'))
            ->where('seo.type', 'article')
            ->where('seo.noindex', false));

        $props = $show->viewData('page')['props'];
        $html = $props['page']['body_html'];

        $this->assertStringContainsString('<h2>Our promise</h2>', $html);
        $this->assertStringContainsString('<strong>short shelf</strong>', $html);
        $this->assertStringContainsString('href="https://example.com"', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onerror', $html);
        $this->assertStringNotContainsString('javascript:', $html);

        $this->assertSame('BreadcrumbList', $props['seo']['json_ld'][0]['@type']);
        $this->assertSame('About Vape Circuit', $props['seo']['json_ld'][0]['itemListElement'][1]['name']);
    }

    public function test_admin_page_index_and_form_props_and_slug_rules(): void
    {
        $this->actingAs($this->admin)->get('/admin/content/pages')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/content/pages/index')
                ->has('pages.data', 0));

        $this->actingAs($this->admin)->get('/admin/content/pages/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/content/pages/form')
                ->where('page', null));

        $this->actingAs($this->admin)->post('/admin/content/pages', $this->pagePayload([
            'title' => 'About Us',
            'slug' => '',
        ]))->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->post('/admin/content/pages', $this->pagePayload([
            'title' => 'About Us',
            'slug' => '',
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('pages', ['slug' => 'about-us-2']);

        $this->actingAs($this->admin)
            ->from('/admin/content/pages/create')
            ->post('/admin/content/pages', $this->pagePayload([
                'title' => 'Bad slug',
                'slug' => 'Bad Slug!',
            ]))
            ->assertRedirect('/admin/content/pages/create')
            ->assertSessionHasErrors('slug');

        $page = Page::query()->where('slug', 'about-us')->firstOrFail();

        $this->actingAs($this->admin)->get("/admin/content/pages/{$page->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $component) => $component
                ->component('admin/content/pages/form')
                ->where('page.slug', 'about-us')
                ->where('page.url', '/pages/about-us'));

        $this->actingAs($this->admin)->get('/admin/content/pages?q=about')
            ->assertOk()
            ->assertInertia(fn (Assert $component) => $component
                ->has('pages.data', 2)
                ->where('filters.q', 'about'));
    }

    public function test_publish_status_scheduling_and_slug_changes_control_public_access(): void
    {
        $this->actingAs($this->admin)->post('/admin/content/pages', $this->pagePayload([
            'slug' => 'about-us',
            'is_published' => false,
        ]))->assertSessionHasNoErrors();

        $page = Page::query()->where('slug', 'about-us')->firstOrFail();

        $this->get('/pages/about-us')->assertNotFound();

        $this->actingAs($this->admin)->put("/admin/content/pages/{$page->id}", $this->pagePayload([
            'slug' => 'about-us',
            'is_published' => true,
        ]))->assertSessionHasNoErrors();

        $this->get('/pages/about-us')->assertOk();

        $this->actingAs($this->admin)->put("/admin/content/pages/{$page->id}", $this->pagePayload([
            'slug' => 'our-story',
            'is_published' => true,
        ]))->assertSessionHasNoErrors();

        $redirect = $this->get('/pages/about-us');
        $redirect->assertStatus(301);
        $this->assertStringEndsWith('/pages/our-story', $redirect->headers->get('Location'));

        $this->assertDatabaseHas('redirects', [
            'old_path' => '/pages/about-us',
            'new_path' => '/pages/our-story',
            'status_code' => 301,
        ]);

        $this->get('/pages/our-story')->assertOk();

        $this->actingAs($this->admin)->delete("/admin/content/pages/{$page->id}")
            ->assertRedirect('/admin/content/pages')
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('pages', ['id' => $page->id]);
        $this->assertDatabaseMissing('redirects', ['new_path' => '/pages/our-story']);
        $this->get('/pages/our-story')->assertNotFound();
    }

    public function test_future_published_pages_stay_hidden_until_their_publish_time(): void
    {
        Carbon::setTestNow('2026-12-22 09:00:00');

        $this->actingAs($this->admin)->post('/admin/content/pages', $this->pagePayload([
            'slug' => 'holiday-hours',
            'published_at' => '2026-12-24 08:00:00',
        ]))->assertSessionHasNoErrors();

        $this->get('/pages/holiday-hours')->assertNotFound();

        $this->travelTo(Carbon::parse('2026-12-24 08:00:00'));

        $this->get('/pages/holiday-hours')->assertOk();

        Carbon::setTestNow();
    }

    public function test_navigation_links_announcement_and_social_settings_are_editable_and_invalidate_cache(): void
    {
        $about = Page::query()->create([
            'title' => 'About Us',
            'slug' => 'about-us',
            'body' => 'About the store.',
            'is_published' => true,
            'show_in_header' => true,
            'show_in_footer' => true,
        ]);
        Page::query()->create([
            'title' => 'Draft Notice',
            'slug' => 'draft-notice',
            'body' => 'Not live yet.',
            'is_published' => false,
            'show_in_header' => true,
            'show_in_footer' => true,
        ]);
        Page::query()->create([
            'title' => 'Shipping & Returns',
            'slug' => 'shipping-returns',
            'body' => 'Shipping details.',
            'is_published' => true,
            'show_in_header' => false,
            'show_in_footer' => true,
        ]);

        // Warm the content cache before saving.
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('storefront.announcement', null));

        $response = $this->actingAs($this->admin)->put('/admin/content/navigation', [
            'header' => [
                ['label' => 'Shop', 'href' => '/shop', 'visible' => true],
                ['label' => 'Contact Us', 'href' => '/contact', 'visible' => false],
            ],
            'footer' => [
                ['label' => 'Contact Us', 'href' => '/contact', 'visible' => false],
                ['label' => 'Shop', 'href' => '/shop', 'visible' => true],
            ],
            'announcement' => [
                'active' => true,
                'text' => 'Free pickup at our Westlands store.',
                'href' => '/contact',
            ],
            'social' => [
                'instagram' => 'https://instagram.com/vapecircuit',
                'facebook' => '',
            ],
        ]);

        $response->assertRedirect('/admin/content/navigation')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Navigation and site settings saved.');

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('storefront.navigation.header', [
                ['label' => 'Shop', 'href' => '/shop'],
                ['label' => 'About Us', 'href' => '/pages/about-us'],
            ])
            ->where('storefront.navigation.footer', [
                ['label' => 'Shop', 'href' => '/shop'],
                ['label' => 'About Us', 'href' => '/pages/about-us'],
                ['label' => 'Shipping & Returns', 'href' => '/pages/shipping-returns'],
            ])
            ->where('storefront.announcement', [
                'text' => 'Free pickup at our Westlands store.',
                'href' => '/contact',
            ])
            ->where('storefront.social', [
                [
                    'network' => 'instagram',
                    'label' => 'Instagram',
                    'href' => 'https://instagram.com/vapecircuit',
                ],
            ]));

        $this->actingAs($this->admin)->get('/admin/content/navigation')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/content/navigation')
                ->where('header.0.label', 'Shop')
                ->where('header.1.visible', false)
                ->where('footer.0.visible', false)
                ->where('announcement.active', true)
                ->where('announcement.text', 'Free pickup at our Westlands store.')
                ->where('social.instagram', 'https://instagram.com/vapecircuit'));

        $this->actingAs($this->admin)->put('/admin/content/navigation', [
            'header' => [],
            'footer' => [],
            'announcement' => ['active' => false, 'text' => 'Unused', 'href' => null],
            'social' => [
                'instagram' => '',
                'facebook' => '',
                'tiktok' => '',
                'x' => '',
                'youtube' => '',
            ],
        ])->assertSessionHasNoErrors();

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('storefront.announcement', null)
            ->where('storefront.social', [])
            ->where('storefront.navigation.header', [
                ['label' => 'About Us', 'href' => '/pages/about-us'],
            ]));
    }

    public function test_navigation_validation_rejects_unsafe_links_and_incomplete_announcement(): void
    {
        $this->actingAs($this->admin)
            ->from('/admin/content/navigation')
            ->put('/admin/content/navigation', [
                'header' => [['label' => 'Run script', 'href' => 'javascript:alert(1)', 'visible' => true]],
                'footer' => [],
            ])
            ->assertRedirect('/admin/content/navigation')
            ->assertSessionHasErrors('header.0.href');

        $this->actingAs($this->admin)
            ->from('/admin/content/navigation')
            ->put('/admin/content/navigation', [
                'header' => [],
                'footer' => [],
                'announcement' => ['active' => true, 'text' => '', 'href' => null],
            ])
            ->assertRedirect('/admin/content/navigation')
            ->assertSessionHasErrors('announcement.text');

        $this->actingAs($this->admin)
            ->from('/admin/content/navigation')
            ->put('/admin/content/navigation', [
                'header' => [],
                'footer' => [],
                'social' => ['instagram' => 'ftp://spam.example'],
            ])
            ->assertRedirect('/admin/content/navigation')
            ->assertSessionHasErrors('social.instagram');
    }

    public function test_homepage_sections_are_ordered_and_can_be_reordered_and_toggled_without_deploy(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('sections.0.type', 'hero')
            ->where('sections.1.type', 'trust_strip')
            ->where('sections.2.type', 'featured_categories')
            ->where('sections.3.type', 'featured_products')
            ->where('sections.4.type', 'promotion')
            ->where('sections.5.type', 'rich_text')
            ->has('sections', 6));

        $this->actingAs($this->admin)->get('/admin/content/homepage')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/content/homepage/index')
                ->has('sections', 6)
                ->where('sections.0.type', 'hero'));

        $trust = HomepageSection::query()->where('type', 'trust_strip')->firstOrFail();
        $hero = HomepageSection::query()->where('type', 'hero')->firstOrFail();

        $this->actingAs($this->admin)
            ->post("/admin/content/homepage/sections/{$trust->id}/move", ['direction' => 'up'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('sections.0.type', 'trust_strip')
            ->where('sections.1.type', 'hero'));

        $this->actingAs($this->admin)
            ->put("/admin/content/homepage/sections/{$hero->id}", ['is_active' => false])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertFalse($hero->fresh()->is_active);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->has('sections', 5)
            ->where('sections.0.type', 'trust_strip'));
    }

    public function test_homepage_section_scheduling_window_filters_public_visibility(): void
    {
        Carbon::setTestNow('2026-12-22 10:00:00');

        $starts = now()->addHour();
        $ends = now()->addHours(2);

        $this->actingAs($this->admin)->post('/admin/content/homepage/sections', [
            'type' => 'promotion',
            'title' => 'Weekend flash sale',
            'subtitle' => 'Two hours only',
            'body' => '**20% off** selected pod kits.',
            'cta_label' => 'Shop the sale',
            'cta_href' => '/shop',
            'highlight' => 'While stocks last',
            'is_active' => true,
            'starts_at' => $starts->format('Y-m-d\TH:i'),
            'ends_at' => $ends->format('Y-m-d\TH:i'),
        ])->assertRedirect('/admin/content/homepage')->assertSessionHasNoErrors();

        $section = HomepageSection::query()->where('title', 'Weekend flash sale')->firstOrFail();

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('sections', function ($sections) use ($section): bool {
                return collect($sections)->pluck('id')->doesntContain($section->id);
            }));

        $this->travelTo($starts->copy()->addMinute());

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('sections', function ($sections) use ($section): bool {
                $match = collect($sections)->firstWhere('id', $section->id);

                return $match !== null
                    && $match['title'] === 'Weekend flash sale'
                    && $match['highlight'] === 'While stocks last'
                    && str_contains($match['body_html'], '<strong>20% off</strong>')
                    && $match['cta_label'] === 'Shop the sale'
                    && $match['cta_href'] === '/shop';
            }));

        $this->travelTo($ends->copy()->addMinute());

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('sections', function ($sections) use ($section): bool {
                return collect($sections)->pluck('id')->doesntContain($section->id);
            }));

        Carbon::setTestNow();
    }

    public function test_homepage_section_validation_rejects_bad_type_schedule_and_cta(): void
    {
        $this->actingAs($this->admin)
            ->from('/admin/content/homepage')
            ->post('/admin/content/homepage/sections', [
                'type' => 'carousel',
                'title' => 'Unknown section',
                'is_active' => true,
            ])
            ->assertRedirect('/admin/content/homepage')
            ->assertSessionHasErrors('type');

        $this->actingAs($this->admin)
            ->from('/admin/content/homepage')
            ->post('/admin/content/homepage/sections', [
                'type' => 'promotion',
                'title' => 'Bad schedule',
                'is_active' => true,
                'starts_at' => now()->addHours(3)->format('Y-m-d\TH:i'),
                'ends_at' => now()->addHour()->format('Y-m-d\TH:i'),
            ])
            ->assertRedirect('/admin/content/homepage')
            ->assertSessionHasErrors('ends_at');

        $this->actingAs($this->admin)
            ->from('/admin/content/homepage')
            ->post('/admin/content/homepage/sections', [
                'type' => 'promotion',
                'title' => 'Unsafe CTA',
                'cta_href' => 'javascript:alert(1)',
                'is_active' => true,
            ])
            ->assertRedirect('/admin/content/homepage')
            ->assertSessionHasErrors('cta_href');
    }

    public function test_homepage_items_can_be_created_reordered_toggled_and_linked_to_catalogue(): void
    {
        $trust = HomepageSection::query()->where('type', 'trust_strip')->firstOrFail();
        $featuredProducts = HomepageSection::query()->where('type', 'featured_products')->firstOrFail();

        $this->actingAs($this->admin)
            ->post("/admin/content/homepage/sections/{$trust->id}/items", [
                'title' => 'Same-day dispatch',
                'subtitle' => 'Order before 3pm.',
                'is_active' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $item = HomepageSectionItem::query()->where('title', 'Same-day dispatch')->firstOrFail();

        $this->actingAs($this->admin)
            ->post("/admin/content/homepage/items/{$item->id}/move", ['direction' => 'up'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('sections.1.items', function ($items): bool {
                return collect($items)->pluck('title')->all() === [
                    'Guest checkout',
                    'Nairobi delivery',
                    'Pickup available',
                    'Same-day dispatch',
                    'Real help',
                ];
            }));

        $this->actingAs($this->admin)
            ->put("/admin/content/homepage/items/{$item->id}", ['is_active' => false])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('sections.1.items', function ($items): bool {
                return collect($items)->pluck('title')->doesntContain('Same-day dispatch');
            }));

        $category = Category::factory()->create([
            'name' => 'Pod Kits',
            'slug' => 'pod-kits',
            'is_active' => true,
        ]);
        $product = Product::factory()->create([
            'name' => 'Mega Pod',
            'slug' => 'mega-pod',
            'category_id' => $category->id,
            'status' => 'published',
            'is_featured' => true,
        ]);

        $this->actingAs($this->admin)
            ->post("/admin/content/homepage/sections/{$featuredProducts->id}/items", [
                'product_id' => $product->id,
                'is_active' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $productItem = HomepageSectionItem::query()
            ->where('homepage_section_id', $featuredProducts->id)
            ->where('product_id', $product->id)
            ->firstOrFail();

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('sections.3.items', function ($items) use ($product): bool {
                $match = collect($items)->firstWhere('title', 'Mega Pod');

                return $match !== null
                    && $match['href'] === $product->urlPath()
                    && $match['image_alt'] === 'Mega Pod'
                    && $match['price'] !== null;
            }));

        $this->actingAs($this->admin)
            ->post("/admin/content/homepage/sections/{$trust->id}/items", ['title' => '', 'is_active' => true])
            ->assertSessionHasErrors('title');

        $this->actingAs($this->admin)
            ->post("/admin/content/homepage/sections/{$trust->id}/items", [
                'title' => 'Run script',
                'href' => 'javascript:alert(1)',
                'is_active' => true,
            ])
            ->assertSessionHasErrors('href');

        $this->actingAs($this->admin)
            ->delete("/admin/content/homepage/items/{$item->id}")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('homepage_section_items', ['id' => $item->id]);
        $this->assertDatabaseHas('homepage_section_items', ['id' => $productItem->id]);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('sections.1.items', function ($items): bool {
                return collect($items)->pluck('title')->doesntContain('Same-day dispatch');
            }));
    }

    public function test_homepage_image_uploads_require_alt_text_and_can_be_removed(): void
    {
        $this->actingAs($this->admin)
            ->from('/admin/content/homepage')
            ->post('/admin/content/homepage/sections', [
                'type' => 'hero',
                'title' => 'Sale banner',
                'image' => UploadedFile::fake()->image('banner.jpg', 1200, 800),
                'image_alt' => '',
                'is_active' => true,
            ])
            ->assertRedirect('/admin/content/homepage')
            ->assertSessionHasErrors('image_alt');

        $this->assertSame(6, HomepageSection::query()->count());

        $this->actingAs($this->admin)
            ->post('/admin/content/homepage/sections', [
                'type' => 'hero',
                'title' => 'Sale banner',
                'image' => UploadedFile::fake()->image('banner.jpg', 1200, 800),
                'image_alt' => 'Summer sale display',
                'is_active' => true,
            ])
            ->assertRedirect('/admin/content/homepage')
            ->assertSessionHasNoErrors();

        $section = HomepageSection::query()->where('title', 'Sale banner')->firstOrFail();
        $this->assertNotNull($section->image_path);
        $this->assertSame('Summer sale display', $section->image_alt);

        Storage::disk('public')->assertExists($section->image_original_path);
        Storage::disk('public')->assertExists($section->image_path.'-960.jpg');
        Storage::disk('public')->assertExists($section->image_path.'-480.jpg');

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('sections', function ($sections): bool {
                $match = collect($sections)->firstWhere('title', 'Sale banner');

                return $match !== null
                    && str_ends_with($match['image'], '-960.jpg')
                    && $match['image_alt'] === 'Summer sale display';
            }));

        $this->actingAs($this->admin)
            ->from('/admin/content/homepage')
            ->post("/admin/content/homepage/sections/{$section->id}", [
                '_method' => 'put',
                'image_alt' => '',
            ])
            ->assertSessionHasErrors('image_alt');

        $this->assertNotNull($section->fresh()->image_path);

        $this->actingAs($this->admin)
            ->post("/admin/content/homepage/sections/{$section->id}", [
                '_method' => 'put',
                'remove_image' => true,
                'image_alt' => '',
            ])
            ->assertSessionHasNoErrors();

        Storage::disk('public')->assertMissing($section->image_original_path);
        Storage::disk('public')->assertMissing($section->image_path.'-960.jpg');

        $section->refresh();
        $this->assertNull($section->image_path);
        $this->assertNull($section->image_alt);
        $this->assertSame('Sale banner', $section->title);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('sections', function ($sections): bool {
                $match = collect($sections)->firstWhere('title', 'Sale banner');

                return $match !== null
                    && $match['image'] === null
                    && $match['image_alt'] === null;
            }));
    }
}
