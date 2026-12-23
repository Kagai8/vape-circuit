<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Services\Settings\StoreSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function seoPayload(array $overrides = []): array
    {
        return array_merge([
            'meta_title' => 'Vape Circuit Nairobi',
            'meta_description' => 'Buy vapes, pods and e-liquids in Nairobi with pickup or delivery.',
            'ga4_id' => '',
            'gsc_verification' => '',
        ], $overrides);
    }

    public function test_google_tag_and_search_console_meta_do_not_render_before_configuration(): void
    {
        $response = $this->get('/');

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('storefront.analytics', [
                'ga4_id' => null,
                'enabled' => false,
            ]));

        $html = $response->getContent();

        $this->assertStringNotContainsString('googletagmanager.com/gtag/js', $html);
        $this->assertStringNotContainsString('send_page_view', $html);
        $this->assertStringNotContainsString('google-site-verification', $html);
    }

    public function test_configuring_ga4_and_search_console_renders_tags_and_clearing_removes_them(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->put('/admin/content/seo', $this->seoPayload([
                'ga4_id' => 'G-abc123xyz4',
                'gsc_verification' => 'abcDEF123_-',
            ]))
            ->assertRedirect('/admin/content/seo')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'SEO and analytics settings saved.');

        $seo = app(StoreSettings::class)->seo();
        $this->assertSame('G-ABC123XYZ4', $seo['ga4_id']);
        $this->assertSame('abcDEF123_-', $seo['gsc_verification']);

        $response = $this->get('/');

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('storefront.analytics', [
                'ga4_id' => 'G-ABC123XYZ4',
                'enabled' => true,
            ]));

        $html = $response->getContent();

        $this->assertStringContainsString(
            'https://www.googletagmanager.com/gtag/js?id=G-ABC123XYZ4',
            $html,
        );
        $this->assertStringContainsString('window.dataLayer = window.dataLayer || [];', $html);
        $this->assertStringContainsString("gtag('js', new Date());", $html);
        $this->assertStringContainsString('G-ABC123XYZ4', $html);
        $this->assertStringContainsString('send_page_view: false', $html);
        $this->assertStringContainsString(
            '<meta name="google-site-verification" content="abcDEF123_-"',
            $html,
        );

        // Caches were warm from the previous request; clearing must take effect immediately.
        $this->actingAs($admin)
            ->put('/admin/content/seo', $this->seoPayload([
                'ga4_id' => '',
                'gsc_verification' => '',
            ]))
            ->assertRedirect('/admin/content/seo')
            ->assertSessionHasNoErrors();

        $cleared = $this->get('/');
        $cleared->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('storefront.analytics', [
                'ga4_id' => null,
                'enabled' => false,
            ]));

        $clearedHtml = $cleared->getContent();
        $this->assertStringNotContainsString('googletagmanager.com/gtag/js', $clearedHtml);
        $this->assertStringNotContainsString('send_page_view', $clearedHtml);
        $this->assertStringNotContainsString('google-site-verification', $clearedHtml);
        $this->assertStringNotContainsString('G-ABC123XYZ4', $clearedHtml);
    }

    public function test_seo_settings_validation_rejects_invalid_analytics_ids(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->from('/admin/content/seo')
            ->put('/admin/content/seo', $this->seoPayload([
                'ga4_id' => 'UA-12345-1',
                'gsc_verification' => 'bad value!',
            ]))
            ->assertRedirect('/admin/content/seo')
            ->assertSessionHasErrors(['ga4_id', 'gsc_verification']);

        $this->assertSame('', app(StoreSettings::class)->seo()['ga4_id']);
        $this->assertSame('', app(StoreSettings::class)->seo()['gsc_verification']);
    }

    public function test_purchase_event_payload_is_exposed_only_for_confirmed_payments_and_contains_no_personal_data(): void
    {
        $customer = User::factory()->create([
            'name' => 'Wanjiku Njoroge',
            'email' => 'wanjiku@example.com',
        ]);

        $order = Order::factory()->paid()->create([
            'user_id' => $customer->id,
            'order_number' => 'VC-ANALYTICS-01',
            'customer_name' => 'Wanjiku Njoroge',
            'customer_email' => 'wanjiku@example.com',
            'customer_phone' => '+254712345678',
            'subtotal' => 6200.0,
            'delivery_fee' => 300.0,
            'total' => 6500.0,
            'delivery_address' => [
                'name' => 'Wanjiku Njoroge',
                'line1' => '12 Waiyaki Way',
                'line2' => 'Apt 4B',
                'area' => 'Westlands',
                'city' => 'Nairobi',
                'postal_code' => '00100',
                'formatted' => '12 Waiyaki Way, Apt 4B, Westlands, Nairobi, Kenya',
                'notes' => 'Call on arrival',
            ],
        ]);

        $order->items()->create([
            'product_name' => 'Nebula Core Pod Kit',
            'variant_name' => '10mg',
            'sku' => 'CORE-10',
            'unit_price' => 2500,
            'quantity' => 2,
            'line_total' => 5000,
            'snapshot' => [],
        ]);

        $secondItem = $order->items()->create([
            'product_name' => 'Frost Mint 30ml',
            'variant_name' => null,
            'sku' => '',
            'unit_price' => 1200,
            'quantity' => 1,
            'line_total' => 1200,
            'snapshot' => [],
        ]);

        $response = $this->actingAs($customer)->get("/orders/{$order->order_number}");

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('OrderConfirmation')
            ->where('analytics.purchase.transaction_id', 'VC-ANALYTICS-01')
            ->where('analytics.purchase.value', 6500)
            ->where('analytics.purchase.shipping', 300)
            ->where('analytics.purchase.currency', 'KES')
            ->has('analytics.purchase.items', 2));

        $props = $response->viewData('page')['props'];
        $purchase = $props['analytics']['purchase'];

        $this->assertSame(
            ['transaction_id', 'value', 'shipping', 'currency', 'items'],
            array_keys($purchase),
        );

        $this->assertSame([
            'transaction_id' => 'VC-ANALYTICS-01',
            'value' => 6500.0,
            'shipping' => 300.0,
            'currency' => 'KES',
            'items' => [
                [
                    'item_id' => 'CORE-10',
                    'item_name' => 'Nebula Core Pod Kit',
                    'item_variant' => '10mg',
                    'price' => 2500.0,
                    'quantity' => 2,
                ],
                [
                    'item_id' => (string) $secondItem->id,
                    'item_name' => 'Frost Mint 30ml',
                    'item_variant' => null,
                    'price' => 1200.0,
                    'quantity' => 1,
                ],
            ],
        ], $purchase);

        $encoded = json_encode($purchase, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        foreach ([
            'wanjiku@example.com',
            '+254712345678',
            'Wanjiku',
            'Waiyaki',
            'Westlands',
            '00100',
            'Call on arrival',
            'Apt 4B',
        ] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $encoded);
        }

        $pending = Order::factory()->create(['user_id' => $customer->id]);

        $this->actingAs($customer)
            ->get("/orders/{$pending->order_number}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('analytics.purchase', null));

        $inReview = Order::factory()->paymentReview()->create(['user_id' => $customer->id]);

        $this->actingAs($customer)
            ->get("/orders/{$inReview->order_number}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('analytics.purchase', null));
    }
}
