<?php

namespace Tests\Feature;

use App\Mail\NewOrderAdminAlert;
use App\Mail\OrderReceivedMail;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Settings\StoreSettings;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PickupAndOwnDriverTest extends TestCase
{
    use RefreshDatabase;

    private int $skuCounter = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Mail::fake();
        $this->seed(RolesAndPermissionsSeeder::class);

        app(StoreSettings::class)->setMany([
            'pickup.name' => 'Vape Circuit Store',
            'pickup.phone' => '+254711223344',
            'pickup.address' => 'Westlands Road, Westlands',
            'pickup.city' => 'Nairobi',
            'contact.email' => 'orders@vapecircuit.co.ke',
        ]);
    }

    /**
     * @param  array<string, mixed>  $variantOverrides
     * @param  array<string, mixed>  $productOverrides
     */
    private function variant(array $variantOverrides = [], array $productOverrides = []): ProductVariant
    {
        $product = Product::factory()->withoutDefaultVariant()->create($productOverrides);
        $this->skuCounter++;

        return $product->variants()->create(array_merge([
            'name' => 'Menthol 20mg',
            'sku' => 'VC-PICK-'.$this->skuCounter,
            'price' => 2500,
            'compare_at_price' => null,
            'stock' => 5,
            'is_active' => true,
            'option_signature' => '',
            'position' => 0,
        ], $variantOverrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function pickupPayload(array $overrides = []): array
    {
        return array_merge([
            'idempotency_key' => (string) Str::uuid(),
            'delivery_method' => 'pickup',
            'customer_name' => 'Wanjiku Njoroge',
            'customer_email' => 'wanjiku@example.com',
            'customer_phone' => '0712 345 678',
            'delivery_notes' => 'Call before pickup',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function deliveryPayload(array $overrides = []): array
    {
        return array_merge([
            'idempotency_key' => (string) Str::uuid(),
            'customer_name' => 'Wanjiku Njoroge',
            'customer_email' => 'wanjiku@example.com',
            'customer_phone' => '0712 345 678',
            'address_line1' => '12 Waiyaki Way',
            'address_line2' => 'Apt 4B',
            'area' => 'Westlands',
            'city' => 'Nairobi',
            'postal_code' => '00100',
            'delivery_notes' => 'Call on arrival',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function settingsPayload(array $overrides = []): array
    {
        return array_merge([
            'delivery_provider' => 'flat_rate',
            'flat_rate_fee' => 300,
            'flat_rate_eta_min' => 30,
            'flat_rate_eta_max' => 60,
            'own_driver_fee' => 300,
            'own_driver_eta_min' => 20,
            'own_driver_eta_max' => 45,
            'pickup_name' => 'Vape Circuit Store',
            'pickup_phone' => '+254711223344',
            'pickup_address' => 'Westlands Road, Westlands',
            'pickup_city' => 'Nairobi',
            'contact_email' => 'orders@vapecircuit.co.ke',
            'contact_location' => 'Westlands, Nairobi',
            'contact_hours' => 'Mon–Sat · 9am–6pm',
            'contact_whatsapp' => '+254799887766',
        ], $overrides);
    }

    private function addToCart(ProductVariant $variant, int $quantity = 1): void
    {
        $this->post('/cart', ['variant_id' => $variant->id, 'quantity' => $quantity])
            ->assertSessionHasNoErrors();
    }

    public function test_checkout_offers_pickup_and_quote_endpoint_returns_a_free_pickup_quote_without_an_address(): void
    {
        $this->travelTo(now()->startOfSecond());

        $variant = $this->variant(['stock' => 5, 'price' => 2500]);
        $this->addToCart($variant, 2);

        $this->get('/checkout')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Checkout')
            ->where('delivery_options.provider', 'flat_rate')
            ->where('delivery_options.provider_label', 'Local flat-rate estimate')
            ->where('delivery_options.pickup', [
                'name' => 'Vape Circuit Store',
                'phone' => '+254711223344',
                'building' => '',
                'address' => 'Westlands Road, Westlands',
                'area' => '',
                'city' => 'Nairobi',
            ]));

        $response = $this->postJson('/checkout/quote', ['delivery_method' => 'pickup']);

        $response->assertOk()
            ->assertJsonPath('delivery_method', 'pickup')
            ->assertJsonPath('quote.provider', 'pickup')
            ->assertJsonPath('quote.provider_label', 'Pickup from store')
            ->assertJsonPath('quote.fee', 0)
            ->assertJsonPath('quote.fee_label', 'KES 0')
            ->assertJsonPath('quote.currency', 'KES')
            ->assertJsonPath('quote.eta_min', 0)
            ->assertJsonPath('quote.eta_max', 0)
            ->assertJsonPath('quote.eta_label', 'Ready for collection')
            ->assertJsonPath('totals.subtotal', 5000)
            ->assertJsonPath('totals.subtotal_label', 'KES 5,000')
            ->assertJsonPath('totals.delivery_fee', 0)
            ->assertJsonPath('totals.delivery_fee_label', 'KES 0')
            ->assertJsonPath('totals.total', 5000)
            ->assertJsonPath('totals.total_label', 'KES 5,000');

        $this->assertStringStartsWith('pickup_', (string) $response->json('quote.quote_id'));
        $this->assertTrue(
            CarbonImmutable::parse($response->json('quote.expires_at'))->equalTo(now()->addMinutes(30)),
        );
    }

    public function test_guest_can_place_a_pickup_order_without_an_address_and_notifications_show_pickup_details(): void
    {
        $this->travelTo(now()->startOfSecond());

        $variant = $this->variant(['stock' => 5, 'price' => 2500]);
        $this->addToCart($variant, 2);

        $response = $this->post('/checkout', $this->pickupPayload());

        $response->assertSessionHasNoErrors();
        $location = (string) $response->headers->get('Location');
        $this->assertStringContainsString('/orders/', $location);
        $this->assertStringContainsString('signature=', $location);

        $order = Order::query()->with('items')->sole();
        $order->all();

        $this->assertNull($order->user_id);
        $this->assertSame(Order::METHOD_PICKUP, $order->delivery_method);
        $this->assertTrue($order->isPickup());
        $this->assertSame('pickup', $order->delivery_provider);
        $this->assertStringStartsWith('pickup_', (string) $order->delivery_quote_id);
        $this->assertSame(0, $order->delivery_eta_min);
        $this->assertSame(0, $order->delivery_eta_max);
        $this->assertNotNull($order->delivery_quote_expires_at);
        $this->assertEquals(5000.0, (float) $order->subtotal);
        $this->assertEquals(0.0, (float) $order->delivery_fee);
        $this->assertEquals(5000.0, (float) $order->total);
        $this->assertSame('+254712345678', $order->customer_phone);
        $this->assertSame('Call before pickup', $order->delivery_notes);
        $this->assertSame(3, $variant->fresh()->stock);
        $this->assertSame(1, $order->items->count());

        $address = $order->delivery_address;

        $this->assertTrue($address['pickup']);
        $this->assertSame('Wanjiku Njoroge', $address['name']);
        $this->assertSame('+254712345678', $address['phone']);
        $this->assertSame('wanjiku@example.com', $address['email']);
        $this->assertSame('Vape Circuit Store', $address['store']['name']);
        $this->assertSame('+254711223344', $address['store']['phone']);
        $this->assertSame('Westlands Road, Westlands', $address['line1']);
        $this->assertNull($address['line2']);
        $this->assertNull($address['area']);
        $this->assertNull($address['postal_code']);
        $this->assertSame('Nairobi', $address['city']);
        $this->assertSame('Westlands Road, Westlands, Nairobi', $address['formatted']);
        $this->assertSame('Call before pickup', $address['notes']);

        $quote = $order->delivery_quote;

        $this->assertSame('pickup', $quote['provider']);
        $this->assertSame('Pickup from store', $quote['provider_label']);
        $this->assertSame('Ready for collection', $quote['eta_label']);
        $this->assertEquals(0.0, (float) $quote['fee']);
        $this->assertSame('KES 0', $quote['fee_label']);
        $this->assertSame('Vape Circuit Store', $quote['pickup']['name']);
        $this->assertSame('Westlands Road, Westlands', $quote['pickup']['address']);
        $this->assertSame('Nairobi', $quote['pickup']['city']);

        $this->get($location)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('OrderConfirmation')
            ->where('order.delivery_method', 'pickup')
            ->where('order.is_pickup', true)
            ->where('order.delivery_fee', 0)
            ->where('order.delivery_fee_label', 'KES 0')
            ->where('order.total', 5000)
            ->where('order.delivery.provider_label', 'Pickup from store')
            ->where('order.delivery.eta_label', 'Ready for collection')
            ->where('order.delivery.pickup.name', 'Vape Circuit Store')
            ->where('order.address.pickup', true)
            ->where('order.address.store.name', 'Vape Circuit Store')
            ->where('order.address.formatted', 'Westlands Road, Westlands, Nairobi'));

        Mail::assertQueuedCount(2);
        Mail::assertQueued(OrderReceivedMail::class, fn (OrderReceivedMail $mail): bool => $mail->hasTo('wanjiku@example.com'));
        Mail::assertQueued(NewOrderAdminAlert::class, fn (NewOrderAdminAlert $mail): bool => $mail->hasTo('orders@vapecircuit.co.ke'));

        $receivedHtml = (new OrderReceivedMail($order, $location))->render();
        $this->assertStringContainsString('Pickup at', $receivedHtml);
        $this->assertStringContainsString('Vape Circuit Store', $receivedHtml);
        $this->assertStringContainsString('Westlands Road, Westlands, Nairobi', $receivedHtml);
        $this->assertStringContainsString('+254711223344', $receivedHtml);
        $this->assertStringNotContainsString('Delivering to', $receivedHtml);

        $alertHtml = (new NewOrderAdminAlert($order))->render();
        $this->assertStringContainsString('pickup order', $alertHtml);
        $this->assertStringContainsString('Pickup:', $alertHtml);
        $this->assertStringContainsString('Westlands Road, Westlands, Nairobi', $alertHtml);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->get('/admin/orders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/orders/index')
                ->where('orders.data.0.delivery_method', 'pickup'));

        $this->actingAs($admin)->get("/admin/orders/{$order->order_number}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/orders/show')
                ->where('order.delivery_method', 'pickup')
                ->where('order.is_pickup', true)
                ->where('order.delivery.provider_label', 'Pickup from store')
                ->where('order.delivery.eta_label', 'Ready for collection')
                ->where('order.delivery.fee_label', 'KES 0')
                ->where('order.delivery.pickup.name', 'Vape Circuit Store')
                ->where('order.address.pickup', true)
                ->where('order.address.store.name', 'Vape Circuit Store'));
    }

    public function test_pickup_details_include_building_and_area_on_checkout_orders_and_emails(): void
    {
        $this->travelTo(now()->startOfSecond());

        app(StoreSettings::class)->setMany([
            'pickup.building' => 'Bihi Towers',
            'pickup.address' => 'Moi Avenue',
            'pickup.area' => 'Westlands',
        ]);

        $variant = $this->variant(['stock' => 5, 'price' => 2500]);
        $this->addToCart($variant, 1);

        $this->get('/checkout')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Checkout')
            ->where('delivery_options.pickup', [
                'name' => 'Vape Circuit Store',
                'phone' => '+254711223344',
                'building' => 'Bihi Towers',
                'address' => 'Moi Avenue',
                'area' => 'Westlands',
                'city' => 'Nairobi',
            ]));

        $response = $this->post('/checkout', $this->pickupPayload());
        $response->assertSessionHasNoErrors();
        $location = (string) $response->headers->get('Location');

        $order = Order::query()->sole();
        $address = $order->delivery_address;

        $this->assertTrue($address['pickup']);
        $this->assertSame('Bihi Towers', $address['building']);
        $this->assertSame('Moi Avenue', $address['line1']);
        $this->assertSame('Westlands', $address['area']);
        $this->assertSame('Nairobi', $address['city']);
        $this->assertSame('Bihi Towers, Moi Avenue, Westlands, Nairobi', $address['formatted']);
        $this->assertSame('Bihi Towers', $address['store']['building']);
        $this->assertSame('Westlands', $address['store']['area']);

        $quote = $order->delivery_quote;
        $this->assertSame('Bihi Towers', $quote['pickup']['building']);
        $this->assertSame('Westlands', $quote['pickup']['area']);
        $this->assertSame('Moi Avenue', $quote['pickup']['address']);

        $this->get($location)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('OrderConfirmation')
            ->where('order.address.formatted', 'Bihi Towers, Moi Avenue, Westlands, Nairobi')
            ->where('order.address.building', 'Bihi Towers')
            ->where('order.address.area', 'Westlands'));

        $receivedHtml = (new OrderReceivedMail($order, $location))->render();
        $this->assertStringContainsString('Bihi Towers, Moi Avenue, Westlands, Nairobi', $receivedHtml);

        $alertHtml = (new NewOrderAdminAlert($order))->render();
        $this->assertStringContainsString('Bihi Towers, Moi Avenue, Westlands, Nairobi', $alertHtml);
    }

    public function test_customer_account_order_and_invoice_show_pickup_instead_of_delivery(): void
    {
        $customer = User::factory()->create([
            'name' => 'Wanjiku Njoroge',
            'email' => 'wanjiku@example.com',
        ]);

        $variant = $this->variant(['stock' => 5, 'price' => 2500]);
        $this->actingAs($customer);
        $this->addToCart($variant, 1);

        $response = $this->actingAs($customer)->post('/checkout', $this->pickupPayload());

        $response->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame($customer->id, $order->user_id);

        $response->assertRedirect(route('orders.show', ['order' => $order->order_number]));

        $this->actingAs($customer)->get("/account/orders/{$order->order_number}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('account/orders/show')
                ->where('order.delivery_method', 'pickup')
                ->where('order.is_pickup', true)
                ->where('order.delivery.provider_label', 'Pickup from store')
                ->where('order.delivery.eta_label', 'Ready for collection')
                ->where('order.delivery.fee_label', 'KES 0')
                ->where('order.delivery.pickup.name', 'Vape Circuit Store')
                ->where('order.address.pickup', true));

        $invoice = $this->actingAs($customer)->get("/account/orders/{$order->order_number}/invoice");

        $invoice->assertOk();
        $invoice->assertSeeText('Pickup from store');
        $invoice->assertSeeText('Pickup & fulfilment');
        $invoice->assertSeeText('Free');
        $invoice->assertSeeText('Westlands Road, Westlands');
    }

    public function test_own_driver_can_be_configured_from_admin_settings_and_used_for_quotes_and_orders(): void
    {
        Http::fake();

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->get('/admin/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/settings/index')
                ->where('settings.delivery_provider', 'flat_rate')
                ->where('settings.own_driver_fee', 300)
                ->where('settings.own_driver_eta_min', 20)
                ->where('settings.own_driver_eta_max', 45)
                ->where('providers', fn ($providers): bool => collect($providers)->pluck('value')->all() === [
                    'flat_rate',
                    'own_driver',
                    'uber_direct',
                ]));

        $this->actingAs($admin)
            ->put('/admin/settings', $this->settingsPayload([
                'delivery_provider' => 'own_driver',
                'own_driver_fee' => 220,
                'own_driver_eta_min' => 15,
                'own_driver_eta_max' => 35,
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Settings saved.');

        $delivery = app(StoreSettings::class)->delivery();
        $this->assertSame('own_driver', $delivery['provider']);
        $this->assertSame(220, $delivery['own_driver_fee']);
        $this->assertSame(15, $delivery['own_driver_eta_min']);
        $this->assertSame(35, $delivery['own_driver_eta_max']);

        $this->actingAs($admin)->get('/admin/settings')
            ->assertInertia(fn (Assert $page) => $page
                ->where('settings.delivery_provider', 'own_driver')
                ->where('settings.own_driver_fee', 220)
                ->where('settings.own_driver_eta_min', 15)
                ->where('settings.own_driver_eta_max', 35));

        $this->actingAs($admin)
            ->from('/admin/settings')
            ->put('/admin/settings', $this->settingsPayload([
                'delivery_provider' => 'own_driver',
                'own_driver_fee' => 220,
                'own_driver_eta_min' => 40,
                'own_driver_eta_max' => 20,
            ]))
            ->assertRedirect('/admin/settings')
            ->assertSessionHasErrors('own_driver_eta_max');

        $unchanged = app(StoreSettings::class)->delivery();
        $this->assertSame(15, $unchanged['own_driver_eta_min']);
        $this->assertSame(35, $unchanged['own_driver_eta_max']);

        $this->app['auth']->forgetGuards();

        $variant = $this->variant(['stock' => 5, 'price' => 2500]);
        $this->addToCart($variant, 1);

        $this->get('/checkout')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('delivery_options.provider', 'own_driver')
            ->where('delivery_options.provider_label', 'Own delivery riders'));

        $quoteResponse = $this->postJson('/checkout/quote', [
            'address_line1' => '12 Waiyaki Way',
            'city' => 'Nairobi',
            'postal_code' => '00100',
        ]);

        $quoteResponse->assertOk()
            ->assertJsonPath('quote.provider', 'own_driver')
            ->assertJsonPath('quote.provider_label', 'Own delivery riders')
            ->assertJsonPath('quote.fee', 220)
            ->assertJsonPath('quote.fee_label', 'KES 220')
            ->assertJsonPath('quote.currency', 'KES')
            ->assertJsonPath('quote.eta_min', 15)
            ->assertJsonPath('quote.eta_max', 35)
            ->assertJsonPath('quote.eta_label', '15–35 min')
            ->assertJsonPath('totals.subtotal', 2500)
            ->assertJsonPath('totals.delivery_fee', 220)
            ->assertJsonPath('totals.delivery_fee_label', 'KES 220')
            ->assertJsonPath('totals.total', 2720)
            ->assertJsonPath('totals.total_label', 'KES 2,720');

        $this->assertStringStartsWith('own_', (string) $quoteResponse->json('quote.quote_id'));

        $checkout = $this->post('/checkout', $this->deliveryPayload());
        $checkout->assertSessionHasNoErrors();

        $order = Order::query()->sole();

        $this->assertSame('own_driver', $order->delivery_provider);
        $this->assertSame(Order::METHOD_DELIVERY, $order->delivery_method);
        $this->assertFalse($order->isPickup());
        $this->assertStringStartsWith('own_', (string) $order->delivery_quote_id);
        $this->assertEquals(220.0, (float) $order->delivery_fee);
        $this->assertEquals(2720.0, (float) $order->total);
        $this->assertSame(15, $order->delivery_eta_min);
        $this->assertSame(35, $order->delivery_eta_max);
        $this->assertSame('own_driver', $order->delivery_quote['provider']);
        $this->assertSame('Own delivery riders', $order->delivery_quote['provider_label']);

        Http::assertNothingSent();
    }
}
