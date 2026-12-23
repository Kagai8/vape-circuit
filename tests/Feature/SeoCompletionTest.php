<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\User;
use App\Services\Settings\StoreSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SeoCompletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_homepage_exposes_meta_and_organization_store_website_structured_data(): void
    {
        app(StoreSettings::class)->setMany([
            'seo.meta_title' => 'Vape Circuit Nairobi — Vape shop',
            'seo.meta_description' => 'Buy vapes, pods and e-liquids in Nairobi with pickup or delivery.',
            'contact.email' => 'orders@vapecircuit.co.ke',
            'pickup.name' => 'Vape Circuit Store',
            'pickup.phone' => '+254711223344',
            'pickup.address' => 'Westlands Road, Westlands',
            'pickup.city' => 'Nairobi',
        ]);

        $response = $this->get('/');
        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('seo.title', 'Vape Circuit Nairobi — Vape shop')
            ->where('seo.description', 'Buy vapes, pods and e-liquids in Nairobi with pickup or delivery.')
            ->where('seo.type', 'website')
            ->where('seo.noindex', false)
            ->where('seo.image', '/og-default.png'));

        $seo = $response->viewData('page')['props']['seo'];
        $home = rtrim(url('/'), '/').'/';

        $this->assertSame($home, $seo['canonical']);
        $this->assertSame('Vape Circuit — vapes, pods and e-liquids in Nairobi', $seo['image_alt']);
        $this->assertCount(3, $seo['json_ld']);

        [$organization, $store, $website] = $seo['json_ld'];

        $this->assertSame('https://schema.org', $organization['@context']);
        $this->assertSame('Organization', $organization['@type']);
        $this->assertSame($home.'#organization', $organization['@id']);
        $this->assertSame('Vape Circuit', $organization['name']);
        $this->assertSame($home, $organization['url']);
        $this->assertSame('orders@vapecircuit.co.ke', $organization['email']);
        $this->assertSame('+254711223344', $organization['telephone']);
        $this->assertSame('ContactPoint', $organization['contactPoint']['@type']);
        $this->assertSame('KE', $organization['contactPoint']['areaServed']);

        $this->assertSame('Store', $store['@type']);
        $this->assertSame($home.'#store', $store['@id']);
        $this->assertSame('Vape Circuit Store', $store['name']);
        $this->assertSame('+254711223344', $store['telephone']);
        $this->assertSame('orders@vapecircuit.co.ke', $store['email']);
        $this->assertSame('KES', $store['priceRange']);
        $this->assertSame('KES', $store['currenciesAccepted']);
        $this->assertSame('Westlands Road, Westlands', $store['address']['streetAddress']);
        $this->assertSame('Nairobi', $store['address']['addressLocality']);
        $this->assertSame('KE', $store['address']['addressCountry']);
        $this->assertSame($home.'#organization', $store['parentOrganization']['@id']);

        $this->assertSame('WebSite', $website['@type']);
        $this->assertSame($home.'#website', $website['@id']);
        $this->assertSame('Vape Circuit', $website['name']);
        $this->assertSame('en-KE', $website['inLanguage']);
        $this->assertSame($home.'#organization', $website['publisher']['@id']);
        $this->assertSame('SearchAction', $website['potentialAction']['@type']);
        $this->assertSame('EntryPoint', $website['potentialAction']['target']['@type']);
        $this->assertSame(
            url('/shop').'?q={search_term_string}',
            $website['potentialAction']['target']['urlTemplate'],
        );
        $this->assertSame('required name=search_term_string', $website['potentialAction']['query-input']);

        $encoded = json_encode($seo['json_ld'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $decoded = json_decode($encoded, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('Organization', $decoded[0]['@type']);
        $this->assertSame('Store', $decoded[1]['@type']);
        $this->assertSame('WebSite', $decoded[2]['@type']);
    }

    public function test_admin_seo_settings_update_homepage_meta_and_invalidate_content_cache(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        // Warm the shared content caches before saving.
        $this->get('/')->assertOk();

        $this->actingAs($admin)
            ->put('/admin/content/seo', [
                'meta_title' => 'Vape Circuit Nairobi',
                'meta_description' => 'Buy vapes, pods and e-liquids in Nairobi with pickup or delivery.',
                'ga4_id' => '',
                'gsc_verification' => '',
            ])
            ->assertRedirect('/admin/content/seo')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'SEO and analytics settings saved.');

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('seo.title', 'Vape Circuit Nairobi')
            ->where('seo.description', 'Buy vapes, pods and e-liquids in Nairobi with pickup or delivery.'));

        $this->actingAs($admin)->get('/admin/content/seo')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/content/seo')
                ->where('seo.title', 'Vape Circuit Nairobi')
                ->where('seo.description', 'Buy vapes, pods and e-liquids in Nairobi with pickup or delivery.')
                ->where('seo.ga4_id', '')
                ->where('seo.gsc_verification', ''));

        $this->actingAs($admin)
            ->from('/admin/content/seo')
            ->put('/admin/content/seo', [
                'meta_title' => '',
                'meta_description' => '',
                'ga4_id' => 'not-a-ga4-id',
                'gsc_verification' => 'bad value!',
            ])
            ->assertRedirect('/admin/content/seo')
            ->assertSessionHasErrors(['meta_title', 'ga4_id', 'gsc_verification']);
    }

    public function test_published_page_exposes_article_meta_and_breadcrumb_structured_data(): void
    {
        Page::query()->create([
            'title' => 'Shipping & Returns',
            'slug' => 'shipping-returns',
            'summary' => null,
            'body' => 'Delivery across Nairobi within 24 hours.',
            'meta_title' => null,
            'meta_description' => null,
            'is_published' => true,
            'show_in_header' => false,
            'show_in_footer' => true,
        ]);

        $seo = $this->get('/pages/shipping-returns')->assertOk()->viewData('page')['props']['seo'];

        $this->assertSame('Shipping & Returns', $seo['title']);
        $this->assertSame('Delivery across Nairobi within 24 hours.', $seo['description']);
        $this->assertSame(url('/pages/shipping-returns'), $seo['canonical']);
        $this->assertSame('/og-default.png', $seo['image']);
        $this->assertSame('Shipping & Returns', $seo['image_alt']);
        $this->assertSame('article', $seo['type']);
        $this->assertFalse($seo['noindex']);
        $this->assertCount(1, $seo['json_ld']);

        $breadcrumbs = $seo['json_ld'][0];
        $this->assertSame('BreadcrumbList', $breadcrumbs['@type']);
        $this->assertSame(['Home', 'Shipping & Returns'], array_column($breadcrumbs['itemListElement'], 'name'));
        $this->assertSame([1, 2], array_column($breadcrumbs['itemListElement'], 'position'));
        $this->assertSame(rtrim(url('/'), '/').'/', $breadcrumbs['itemListElement'][0]['item']);
        $this->assertSame(url('/pages/shipping-returns'), $breadcrumbs['itemListElement'][1]['item']);
    }

    public function test_sitemap_lists_only_public_urls(): void
    {
        $devices = Category::factory()->create([
            'name' => 'Devices',
            'slug' => 'devices',
            'is_active' => true,
        ]);
        $pods = Category::factory()->create([
            'name' => 'Pod Kits',
            'slug' => 'pod-kits',
            'parent_id' => $devices->id,
            'is_active' => true,
        ]);
        $hidden = Category::factory()->create([
            'name' => 'Hidden Category',
            'slug' => 'hidden-category',
            'is_active' => false,
        ]);
        Category::factory()->create([
            'name' => 'Orphaned Child',
            'slug' => 'orphaned-child',
            'parent_id' => $hidden->id,
            'is_active' => true,
        ]);

        Product::factory()->create([
            'name' => 'Nebula Core Pod Kit',
            'slug' => 'nebula-core-pod-kit',
            'category_id' => $pods->id,
            'status' => 'published',
        ]);
        Product::factory()->draft()->create([
            'name' => 'Draft Kit',
            'slug' => 'draft-kit',
            'category_id' => $pods->id,
        ]);
        Product::factory()->create([
            'name' => 'Hidden Product',
            'slug' => 'hidden-product',
            'category_id' => $hidden->id,
            'status' => 'published',
        ]);

        Page::query()->create([
            'title' => 'Shipping & Returns',
            'slug' => 'shipping-returns',
            'body' => 'Shipping details.',
            'is_published' => true,
        ]);
        Page::query()->create([
            'title' => 'Draft FAQ',
            'slug' => 'draft-faq',
            'body' => 'Not ready.',
            'is_published' => false,
        ]);
        Page::query()->create([
            'title' => 'Scheduled FAQ',
            'slug' => 'scheduled-faq',
            'body' => 'Not yet.',
            'is_published' => true,
            'published_at' => now()->addDay(),
        ]);

        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $this->assertStringContainsString('application/xml', (string) $response->headers->get('Content-Type'));

        $content = $response->getContent();

        $this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $content);
        $this->assertStringContainsString('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', $content);

        preg_match_all('#<loc>([^<]+)</loc>#', $content, $matches);
        $locs = $matches[1];

        $this->assertContains(rtrim(url('/'), '/').'/', $locs);
        $this->assertContains(url('/shop'), $locs);
        $this->assertContains(url('/contact'), $locs);
        $this->assertContains(url('/shop/devices'), $locs);
        $this->assertContains(url('/shop/devices/pod-kits'), $locs);
        $this->assertContains(url('/products/nebula-core-pod-kit'), $locs);
        $this->assertContains(url('/pages/shipping-returns'), $locs);

        $this->assertNotContains(url('/shop/hidden-category'), $locs);
        $this->assertNotContains(url('/shop/hidden-category/orphaned-child'), $locs);
        $this->assertNotContains(url('/products/draft-kit'), $locs);
        $this->assertNotContains(url('/products/hidden-product'), $locs);
        $this->assertNotContains(url('/pages/draft-faq'), $locs);
        $this->assertNotContains(url('/pages/scheduled-faq'), $locs);

        $this->assertCount(7, $locs);
        $this->assertCount(count($locs), array_unique($locs));
    }

    public function test_robots_txt_route_is_plain_text_with_admin_and_checkout_exclusions_and_sitemap(): void
    {
        $response = $this->get('/robots.txt');

        $response->assertOk();
        $this->assertStringContainsString('text/plain', (string) $response->headers->get('Content-Type'));

        $content = $response->getContent();

        $this->assertStringContainsString("User-agent: *\n", $content);
        $this->assertStringContainsString("Allow: /\n", $content);
        $this->assertStringContainsString("Disallow: /admin\n", $content);
        $this->assertStringContainsString("Disallow: /account\n", $content);
        $this->assertStringContainsString("Disallow: /cart\n", $content);
        $this->assertStringContainsString("Disallow: /checkout\n", $content);
        $this->assertStringContainsString("Disallow: /payments\n", $content);
        $this->assertStringContainsString("Disallow: /orders\n", $content);
        $this->assertStringContainsString('Sitemap: '.url('/sitemap.xml')."\n", $content);
    }

    public function test_unknown_or_unpublished_content_returns_clean_404_responses(): void
    {
        $category = Category::factory()->create([
            'name' => 'Devices',
            'slug' => 'devices',
            'is_active' => true,
        ]);
        Product::factory()->draft()->create([
            'name' => 'Draft Kit',
            'slug' => 'draft-kit',
            'category_id' => $category->id,
        ]);
        Page::query()->create([
            'title' => 'Draft FAQ',
            'slug' => 'draft-faq',
            'body' => 'Not ready.',
            'is_published' => false,
        ]);

        foreach ([
            '/pages/missing-page',
            '/pages/draft-faq',
            '/products/missing-product',
            '/products/draft-kit',
            '/shop/missing-category',
        ] as $url) {
            $this->get($url)
                ->assertNotFound()
                ->assertInertia(fn (Assert $page) => $page->component('errors/404'));
        }
    }
}
