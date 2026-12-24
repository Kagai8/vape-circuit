<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Delivery\DeliveryQuoteException;
use App\Services\Settings\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    private int $skuCounter = 0;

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
            'sku' => 'VC-CHK-'.$this->skuCounter,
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
    private function payload(array $overrides = []): array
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
     * @return array<string, mixed>
     */
    private function addressPayload(array $overrides = []): array
    {
        return array_merge([
            'address_line1' => '12 Waiyaki Way',
            'address_line2' => 'Apt 4B',
            'area' => 'Westlands',
            'city' => 'Nairobi',
            'postal_code' => '00100',
        ], $overrides);
    }

    private function addToGuestCart(ProductVariant $variant, int $quantity = 1): void
    {
        $this->post('/cart', ['variant_id' => $variant->id, 'quantity' => $quantity])
            ->assertSessionHasNoErrors();
    }

    public function test_guest_can_view_checkout_with_a_cart_summary(): void
    {
        $variant = $this->variant();
        $this->addToGuestCart($variant, 2);

        $this->get('/checkout')->assertInertia(fn (Assert $page) => $page
            ->component('Checkout')
            ->where('cart.count', 2)
            ->where('cart.subtotal', 5000)
            ->where('cart.items.0.quantity', 2)
            ->where('defaults.customer_name', '')
            ->where('defaults.customer_email', '')
            ->where('reservation_minutes', 30)
            ->whereType('idempotency_key', 'string'));
    }

    public function test_checkout_redirects_to_cart_when_empty_or_when_items_have_issues(): void
    {
        $this->get('/checkout')
            ->assertRedirect('/cart')
            ->assertSessionHas('info', 'Your cart is empty — add something first.');

        $variant = $this->variant(['stock' => 5]);
        $this->addToGuestCart($variant, 2);
        $variant->update(['stock' => 1]);

        $this->get('/checkout')
            ->assertRedirect('/cart')
            ->assertSessionHas('error', 'Some items in your cart need attention before checkout.');
    }

    public function test_quote_endpoint_returns_delivery_quote_and_totals(): void
    {
        $this->postJson('/checkout/quote', $this->addressPayload())
            ->assertStatus(422)
            ->assertJson(['message' => 'Your cart is empty.']);

        $variant = $this->variant();
        $this->addToGuestCart($variant, 2);

        $response = $this->postJson('/checkout/quote', $this->addressPayload());

        $response->assertOk()
            ->assertJsonPath('quote.provider', 'flat_rate')
            ->assertJsonPath('quote.provider_label', 'Local flat-rate estimate')
            ->assertJsonPath('quote.fee', 300)
            ->assertJsonPath('quote.fee_label', 'KES 300')
            ->assertJsonPath('quote.currency', 'KES')
            ->assertJsonPath('quote.eta_min', 30)
            ->assertJsonPath('quote.eta_max', 60)
            ->assertJsonPath('quote.eta_label', '30–60 min')
            ->assertJsonPath('totals.subtotal', 5000)
            ->assertJsonPath('totals.subtotal_label', 'KES 5,000')
            ->assertJsonPath('totals.delivery_fee', 300)
            ->assertJsonPath('totals.delivery_fee_label', 'KES 300')
            ->assertJsonPath('totals.total', 5300)
            ->assertJsonPath('totals.total_label', 'KES 5,300');

        $this->assertNotEmpty($response->json('quote.quote_id'));
        $this->assertNotEmpty($response->json('quote.expires_at'));

        $this->postJson('/checkout/quote', $this->addressPayload([
            'address_line1' => '',
            'city' => '',
            'postal_code' => 'abc',
        ]))->assertStatus(422)->assertJsonValidationErrors(['address_line1', 'city', 'postal_code']);
    }

    public function test_quote_endpoint_changes_the_delivery_fee_based_on_location_distance(): void
    {
        $variant = $this->variant();
        $this->addToGuestCart($variant, 2);

        $near = $this->postJson('/checkout/quote', $this->addressPayload([
            'latitude' => -1.2570,
            'longitude' => 36.8065,
        ]));

        $near->assertOk()
            ->assertJsonPath('quote.fee', 355.6)
            ->assertJsonPath('quote.fee_label', 'KES 355.60')
            ->assertJsonPath('quote.distance_km', 1.1)
            ->assertJsonPath('totals.delivery_fee', 355.6)
            ->assertJsonPath('totals.total', 5355.6)
            ->assertJsonPath('totals.total_label', 'KES 5,355.60');

        $farther = $this->postJson('/checkout/quote', $this->addressPayload([
            'latitude' => -1.2570,
            'longitude' => 36.8265,
        ]));

        $farther->assertOk()
            ->assertJsonPath('quote.distance_km', 2.5)
            ->assertJsonPath('quote.fee', 424.3);

        $withoutPin = $this->postJson('/checkout/quote', $this->addressPayload());
        $withoutPin->assertOk()
            ->assertJsonPath('quote.fee', 300)
            ->assertJsonPath('quote.distance_km', null);
    }

    public function test_order_uses_the_distance_based_delivery_fee_when_coordinates_are_supplied(): void
    {
        $this->travelTo(now()->startOfSecond());

        $variant = $this->variant(['stock' => 5, 'price' => 2500]);
        $this->addToGuestCart($variant, 2);

        $response = $this->post('/checkout', $this->payload([
            'latitude' => -1.2570,
            'longitude' => 36.8065,
        ]));

        $response->assertSessionHasNoErrors();
        $this->assertStringContainsString('/orders/', (string) $response->headers->get('Location'));

        $order = Order::query()->sole();
        $this->assertEquals(355.6, (float) $order->delivery_fee);
        $this->assertEquals(5355.6, (float) $order->total);
        $this->assertSame(1.1, $order->delivery_quote['distance_km']);
        $this->assertSame(-1.257, $order->delivery_address['latitude']);
        $this->assertSame(36.8065, $order->delivery_address['longitude']);
    }

    public function test_quote_endpoint_returns_service_unavailable_when_the_provider_fails(): void
    {
        app(StoreSettings::class)->set('delivery.provider', 'uber_direct');

        $variant = $this->variant();
        $this->addToGuestCart($variant, 1);

        $this->postJson('/checkout/quote', $this->addressPayload())
            ->assertStatus(503)
            ->assertJson(['message' => DeliveryQuoteException::UNAVAILABLE_MESSAGE]);
    }

    public function test_guest_can_place_an_order_and_view_a_signed_confirmation(): void
    {
        $this->travelTo(now()->startOfSecond());

        $variant = $this->variant(['stock' => 5, 'price' => 2500]);
        $product = $variant->product;
        $this->addToGuestCart($variant, 2);

        $response = $this->post('/checkout', $this->payload());

        $response->assertSessionHasNoErrors();
        $location = (string) $response->headers->get('Location');
        $this->assertStringContainsString('/orders/', $location);
        $this->assertStringContainsString('signature=', $location);

        $order = Order::query()->with('items')->sole();
        $order->all();

        $this->assertSame('pending_payment', $order->status);
        $this->assertNull($order->user_id);
        $this->assertStringStartsWith('VC-', $order->order_number);
        $this->assertSame('Wanjiku Njoroge', $order->customer_name);
        $this->assertSame('wanjiku@example.com', $order->customer_email);
        $this->assertSame('+254712345678', $order->customer_phone);
        $this->assertSame('Call on arrival', $order->delivery_notes);
        $this->assertSame('KES', $order->currency);
        $this->assertEquals(5000.0, (float) $order->subtotal);
        $this->assertEquals(300.0, (float) $order->delivery_fee);
        $this->assertEquals(5300.0, (float) $order->total);
        $this->assertSame('flat_rate', $order->delivery_provider);
        $this->assertStringStartsWith('flat_', (string) $order->delivery_quote_id);
        $this->assertSame(30, $order->delivery_eta_min);
        $this->assertSame(60, $order->delivery_eta_max);
        $this->assertNotNull($order->delivery_quote_expires_at);
        $this->assertNotNull($order->placed_at);
        $this->assertNotNull($order->stock_reserved_until);
        $this->assertTrue(
            $order->stock_reserved_until->equalTo($order->placed_at->copy()->addMinutes(30)),
            'Stock should be reserved for the configured reservation window.',
        );

        $address = $order->delivery_address;
        $this->assertSame('12 Waiyaki Way', $address['line1']);
        $this->assertSame('Apt 4B', $address['line2']);
        $this->assertSame('Westlands', $address['area']);
        $this->assertSame('Nairobi', $address['city']);
        $this->assertSame('00100', $address['postal_code']);
        $this->assertSame('Call on arrival', $address['notes']);
        $this->assertStringContainsString('12 Waiyaki Way, Apt 4B, Westlands, Nairobi, Kenya', $address['formatted']);

        $quote = $order->delivery_quote;
        $this->assertSame('flat_rate', $quote['provider']);
        $this->assertSame('Local flat-rate estimate', $quote['provider_label']);
        $this->assertSame(300.0, (float) $quote['fee']);
        $this->assertSame('30–60 min', $quote['eta_label']);
        $this->assertSame('Vape Circuit', $quote['pickup']['name']);

        $item = $order->items->sole();
        $this->assertSame($product->id, $item->product_id);
        $this->assertSame($variant->id, $item->product_variant_id);
        $this->assertSame($product->name, $item->product_name);
        $this->assertSame('Menthol 20mg', $item->variant_name);
        $this->assertSame('VC-CHK-1', $item->sku);
        $this->assertEquals(2500.0, (float) $item->unit_price);
        $this->assertSame(2, $item->quantity);
        $this->assertEquals(5000.0, (float) $item->line_total);
        $this->assertSame($product->urlPath(), $item->snapshot['product_url']);
        $this->assertSame($product->slug, $item->snapshot['product_slug']);

        $variant->refresh();
        $this->assertSame(3, $variant->stock);
        $movement = StockMovement::query()->where('product_variant_id', $variant->id)->sole();
        $this->assertSame(-2, (int) $movement->quantity);
        $this->assertSame('order', $movement->reason);
        $this->assertStringContainsString($order->order_number, (string) $movement->note);

        $this->assertDatabaseCount('cart_items', 0);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('cart.count', 0)
            ->where('cart.items', []));

        $this->get($location)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('OrderConfirmation')
            ->where('order.order_number', $order->order_number)
            ->where('order.status', 'pending_payment')
            ->where('order.status_label', 'Awaiting payment')
            ->where('order.customer.name', 'Wanjiku Njoroge')
            ->where('order.customer.email', 'wanjiku@example.com')
            ->where('order.customer.phone', '+254712345678')
            ->where('order.subtotal', 5000)
            ->where('order.subtotal_label', 'KES 5,000')
            ->where('order.delivery_fee', 300)
            ->where('order.delivery_fee_label', 'KES 300')
            ->where('order.total', 5300)
            ->where('order.total_label', 'KES 5,300')
            ->where('order.items.0.product_name', $product->name)
            ->where('order.items.0.variant_name', 'Menthol 20mg')
            ->where('order.items.0.quantity', 2)
            ->where('order.items.0.line_total_label', 'KES 5,000')
            ->where('order.items.0.product_url', $product->urlPath())
            ->where('order.delivery.provider_label', 'Local flat-rate estimate')
            ->where('order.delivery.eta_label', '30–60 min')
            ->where('order.address.formatted', $address['formatted'])
            ->where('order.notes', 'Call on arrival')
            ->where('order.payment.status', null)
            ->where('order.payment.status_label', null)
            ->where('order.payment.reference', null)
            ->where('order.payment.method', null)
            ->where('order.payment.provider', null)
            ->where('order.payment.provider_label', 'Fake gateway (local & test)')
            ->where('order.payment.amount_label', 'KES 5,300')
            ->where('order.payment.payable', true)
            ->whereType('order.payment.pay_url', 'string')
            ->where('order.payment.payments_enabled', true)
            ->where('order.payment.return_state', null)
            ->whereType('order.payment.message', 'string'));

        $this->get('/orders/'.$order->order_number)->assertForbidden();

        $tampered = preg_replace('/(signature=)[^&]+/', '$1'.str_repeat('a', 64), $location);
        $this->get($tampered)->assertForbidden();

        $this->travel(31)->days();
        $this->get($location)->assertForbidden();
    }

    public function test_signed_in_customer_can_place_an_order_and_view_it_without_a_signed_link(): void
    {
        $variant = $this->variant();
        $customer = User::factory()->create([
            'name' => 'Brian Kamau',
            'email' => 'brian@example.com',
        ]);
        $otherCustomer = User::factory()->create();

        $this->actingAs($customer);
        $this->addToGuestCart($variant, 1);

        $this->get('/checkout')->assertInertia(fn (Assert $page) => $page
            ->component('Checkout')
            ->where('defaults.customer_name', 'Brian Kamau')
            ->where('defaults.customer_email', 'brian@example.com'));

        $response = $this->post('/checkout', $this->payload([
            'customer_name' => 'Brian Kamau',
            'customer_email' => 'brian@example.com',
            'customer_phone' => '+254711223344',
        ]));
        $response->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame($customer->id, $order->user_id);
        $this->assertSame('+254711223344', $order->customer_phone);
        $this->assertSame(
            route('orders.show', ['order' => $order->order_number]),
            $response->headers->get('Location'),
        );

        $this->actingAs($customer)
            ->get('/orders/'.$order->order_number)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OrderConfirmation')
                ->where('order.order_number', $order->order_number));

        $this->actingAs($otherCustomer)
            ->get('/orders/'.$order->order_number)
            ->assertForbidden();
    }

    public function test_order_placement_reprices_every_line_from_current_catalog_prices(): void
    {
        $variant = $this->variant(['price' => 2500, 'stock' => 5]);
        $this->addToGuestCart($variant, 2);

        $variant->update(['price' => 3000]);

        $this->post('/checkout', $this->payload())->assertSessionHasNoErrors();

        $order = Order::query()->with('items')->sole();
        $item = $order->items->sole();

        $this->assertEquals(3000.0, (float) $item->unit_price);
        $this->assertEquals(6000.0, (float) $item->line_total);
        $this->assertEquals(6000.0, (float) $order->subtotal);
        $this->assertEquals(300.0, (float) $order->delivery_fee);
        $this->assertEquals(6300.0, (float) $order->total);
    }

    public function test_order_placement_rejects_items_that_became_out_of_stock_and_leaves_the_cart_intact(): void
    {
        $variant = $this->variant(['stock' => 5]);
        $this->addToGuestCart($variant, 2);

        $variant->update(['stock' => 1]);

        $this->from('/checkout')
            ->post('/checkout', $this->payload())
            ->assertRedirect('/checkout')
            ->assertSessionHasErrors('cart');

        $message = session('errors')->first('cart');
        $this->assertStringContainsString('Only 1 left in stock', $message);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertSame(1, $variant->fresh()->stock);
        $this->assertDatabaseHas('cart_items', [
            'product_variant_id' => $variant->id,
            'quantity' => 2,
        ]);
    }

    public function test_order_placement_rejects_unavailable_items_and_rolls_back_partial_lines(): void
    {
        $available = $this->variant(['stock' => 5]);
        $other = $this->variant(['stock' => 5]);

        $this->addToGuestCart($available, 2);
        $this->addToGuestCart($other, 2);

        $other->update(['stock' => 1]);

        $this->from('/checkout')
            ->post('/checkout', $this->payload())
            ->assertRedirect('/checkout')
            ->assertSessionHasErrors('cart');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertSame(5, $available->fresh()->stock);
        $this->assertSame(1, $other->fresh()->stock);

        $inactive = $this->variant(['stock' => 5]);
        $this->addToGuestCart($inactive, 1);
        $inactive->update(['is_active' => false]);
        // Remove the two older lines so only the inactive line remains.
        CartItem::query()->whereIn('product_variant_id', [$available->id, $other->id])->delete();

        $this->from('/checkout')
            ->post('/checkout', $this->payload())
            ->assertRedirect('/checkout')
            ->assertSessionHasErrors('cart');

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_stock_cannot_be_oversold_when_two_customers_compete_for_the_last_unit(): void
    {
        $variant = $this->variant(['stock' => 1]);

        $cartA = Cart::query()->create(['guest_token' => (string) Str::uuid()]);
        $cartA->items()->create(['product_variant_id' => $variant->id, 'quantity' => 1]);
        $cartB = Cart::query()->create(['guest_token' => (string) Str::uuid()]);
        $cartB->items()->create(['product_variant_id' => $variant->id, 'quantity' => 1]);

        $this->withSession(['cart_token' => $cartA->guest_token])
            ->post('/checkout', $this->payload(['customer_email' => 'first@example.com']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(0, $variant->fresh()->stock);

        $this->withSession(['cart_token' => $cartB->guest_token])
            ->from('/checkout')
            ->post('/checkout', $this->payload(['customer_email' => 'second@example.com']))
            ->assertRedirect('/checkout')
            ->assertSessionHasErrors('cart');

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame(0, $variant->fresh()->stock);
        $this->assertDatabaseHas('cart_items', [
            'cart_id' => $cartB->id,
            'product_variant_id' => $variant->id,
            'quantity' => 1,
        ]);
    }

    public function test_duplicate_submission_with_the_same_idempotency_key_returns_the_same_order(): void
    {
        $variant = $this->variant(['stock' => 5]);
        $this->addToGuestCart($variant, 2);

        $payload = $this->payload(['idempotency_key' => 'checkout-attempt-123']);

        $first = $this->post('/checkout', $payload);
        $first->assertSessionHasNoErrors();

        $second = $this->post('/checkout', $payload);
        $second->assertSessionHasNoErrors();

        $this->assertSame(
            parse_url((string) $first->headers->get('Location'), PHP_URL_PATH),
            parse_url((string) $second->headers->get('Location'), PHP_URL_PATH),
        );
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame(3, $variant->fresh()->stock);
    }

    public function test_order_placement_validates_contact_and_delivery_details(): void
    {
        $variant = $this->variant();
        $this->addToGuestCart($variant, 1);

        $this->from('/checkout')
            ->post('/checkout', [
                'idempotency_key' => '',
                'customer_name' => '',
                'customer_email' => 'not-an-email',
                'customer_phone' => '12345',
                'address_line1' => '',
                'city' => '',
                'postal_code' => '12',
            ])
            ->assertRedirect('/checkout')
            ->assertSessionHasErrors([
                'idempotency_key',
                'customer_name',
                'customer_email',
                'customer_phone',
                'address_line1',
                'city',
                'postal_code',
            ]);

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(5, $variant->fresh()->stock);
        $this->assertDatabaseCount('cart_items', 1);
    }

    public function test_order_placement_accepts_common_kenyan_phone_formats(): void
    {
        $variant = $this->variant();

        foreach (['0712345678' => '+254712345678', '+254 712 345 678' => '+254712345678', '254712345678' => '+254712345678', '0112345678' => '+254112345678', '712345678' => '+254712345678'] as $input => $expected) {
            $this->post('/cart', ['variant_id' => $variant->id, 'quantity' => 1])->assertSessionHasNoErrors();

            $this->post('/checkout', $this->payload([
                'idempotency_key' => 'phone-'.md5((string) $input),
                'customer_phone' => (string) $input,
            ]))->assertSessionHasNoErrors();

            $order = Order::query()->latest('id')->firstOrFail();
            $this->assertSame($expected, $order->customer_phone, "Failed normalising {$input}");
        }

        $this->assertDatabaseCount('orders', 5);
    }

    public function test_order_placement_shows_a_friendly_error_when_delivery_quote_is_unavailable(): void
    {
        app(StoreSettings::class)->set('delivery.provider', 'uber_direct');

        $variant = $this->variant();
        $this->addToGuestCart($variant, 1);

        $this->from('/checkout')
            ->post('/checkout', $this->payload())
            ->assertRedirect('/checkout')
            ->assertSessionHasErrors(['delivery' => DeliveryQuoteException::UNAVAILABLE_MESSAGE]);

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(5, $variant->fresh()->stock);
        $this->assertDatabaseCount('cart_items', 1);
    }

    public function test_expired_orders_release_reserved_stock_exactly_once(): void
    {
        $this->travelTo(now()->startOfSecond());

        $variant = $this->variant(['stock' => 5]);
        $this->addToGuestCart($variant, 2);

        $this->post('/checkout', $this->payload())->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame(3, $variant->fresh()->stock);

        // Still within the reservation window: nothing is released yet.
        $this->travel(10)->minutes();
        $this->artisan('orders:release-expired')->assertSuccessful();
        $this->assertSame(3, $variant->fresh()->stock);
        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
        $this->assertNull($order->fresh()->stock_released_at);

        $this->travel(21)->minutes();
        $this->artisan('orders:release-expired')->assertSuccessful();

        $order->refresh();
        $this->assertSame(Order::STATUS_EXPIRED, $order->status);
        $this->assertNotNull($order->stock_released_at);
        $this->assertSame(5, $variant->fresh()->stock);

        $movements = StockMovement::query()
            ->where('product_variant_id', $variant->id)
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $movements);
        $this->assertSame('order', $movements[0]->reason);
        $this->assertSame(-2, (int) $movements[0]->quantity);
        $this->assertSame('order_expired', $movements[1]->reason);
        $this->assertSame(2, (int) $movements[1]->quantity);
        $this->assertStringContainsString($order->order_number, (string) $movements[1]->note);

        // Running the sweep again must not double-release stock.
        $this->artisan('orders:release-expired')->assertSuccessful();
        $this->assertSame(5, $variant->fresh()->stock);
        $this->assertSame(2, StockMovement::query()->count());
    }
}
