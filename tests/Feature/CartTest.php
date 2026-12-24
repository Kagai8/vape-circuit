<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CartTest extends TestCase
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
            'sku' => 'VC-CART-'.$this->skuCounter,
            'price' => 2500,
            'compare_at_price' => null,
            'stock' => 5,
            'is_active' => true,
            'option_signature' => '',
            'position' => 0,
        ], $variantOverrides));
    }

    public function test_guest_can_add_an_item_and_the_cart_persists_with_a_live_count(): void
    {
        $variant = $this->variant();

        $this->post('/cart', ['variant_id' => $variant->id, 'quantity' => 2])
            ->assertRedirect()
            ->assertSessionHas('success', "{$variant->product->name} added to your cart.")
            ->assertSessionHas('flash_detail', 'Menthol 20mg · KES 2,500 · Qty 2');

        $cart = Cart::query()->firstOrFail();
        $this->assertNotNull($cart->guest_token);
        $this->assertDatabaseHas('cart_items', [
            'cart_id' => $cart->id,
            'product_variant_id' => $variant->id,
            'quantity' => 2,
        ]);

        $this->get('/cart')->assertInertia(fn (Assert $page) => $page
            ->component('Cart')
            ->where('cart.count', 2)
            ->where('cart.item_count', 2)
            ->where('cart.line_count', 1)
            ->where('cart.subtotal', 5000)
            ->where('cart.subtotal_label', 'KES 5,000')
            ->where('cart.has_issues', false)
            ->where('cart.items.0.product_name', $variant->product->name)
            ->where('cart.items.0.variant_name', 'Menthol 20mg')
            ->where('cart.items.0.quantity', 2)
            ->where('cart.items.0.line_total', 5000)
            ->where('cart.items.0.available', true)
            ->where('cart.items.0.max_quantity', 5));

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('cart.count', 2));
    }

    public function test_adding_the_same_variant_again_increments_the_line_quantity(): void
    {
        $variant = $this->variant(['stock' => 8]);

        $this->post('/cart', ['variant_id' => $variant->id, 'quantity' => 2]);
        $this->post('/cart', ['variant_id' => $variant->id, 'quantity' => 3]);

        $this->assertDatabaseCount('cart_items', 1);
        $this->assertDatabaseHas('cart_items', [
            'product_variant_id' => $variant->id,
            'quantity' => 5,
        ]);
    }

    public function test_cart_enforces_per_line_quantity_limits(): void
    {
        config(['storefront.cart.max_quantity_per_line' => 4]);
        $variant = $this->variant(['stock' => 20]);

        $this->post('/cart', ['variant_id' => $variant->id, 'quantity' => 3])
            ->assertSessionHasNoErrors();

        $this->post('/cart', ['variant_id' => $variant->id, 'quantity' => 2])
            ->assertSessionHasErrors(['cart' => 'You can order up to 4 of this item at a time.']);

        $this->assertDatabaseHas('cart_items', [
            'product_variant_id' => $variant->id,
            'quantity' => 3,
        ]);

        $item = CartItem::query()->firstOrFail();

        $this->patch("/cart/items/{$item->id}", ['quantity' => 5])
            ->assertSessionHasErrors('quantity');

        $this->assertDatabaseHas('cart_items', ['id' => $item->id, 'quantity' => 3]);
    }

    public function test_cart_validates_against_stock_and_can_be_updated_and_removed(): void
    {
        $variant = $this->variant(['stock' => 3]);

        $this->post('/cart', ['variant_id' => $variant->id, 'quantity' => 4])
            ->assertSessionHasErrors(['cart' => 'Only 3 left in stock.']);

        $this->assertDatabaseCount('cart_items', 0);

        $this->post('/cart', ['variant_id' => $variant->id, 'quantity' => 2])
            ->assertSessionHasNoErrors();

        $item = CartItem::query()->firstOrFail();

        $this->patch("/cart/items/{$item->id}", ['quantity' => 3])
            ->assertSessionHas('success', 'Cart updated.');
        $this->assertDatabaseHas('cart_items', ['id' => $item->id, 'quantity' => 3]);

        $this->delete("/cart/items/{$item->id}")
            ->assertSessionHas('success', 'Removed from cart.');
        $this->assertDatabaseCount('cart_items', 0);
    }

    public function test_cart_rejects_inactive_or_out_of_stock_variants_and_draft_products(): void
    {
        $outOfStock = $this->variant(['stock' => 0]);
        $inactive = $this->variant(['is_active' => false]);
        $draft = $this->variant([], ['status' => Product::STATUS_DRAFT]);

        $this->post('/cart', ['variant_id' => $outOfStock->id, 'quantity' => 1])
            ->assertSessionHasErrors(['cart' => 'This item is out of stock.']);

        $this->post('/cart', ['variant_id' => $inactive->id, 'quantity' => 1])
            ->assertSessionHasErrors(['cart' => 'That product option is no longer available.']);

        $this->post('/cart', ['variant_id' => $draft->id, 'quantity' => 1])
            ->assertSessionHasErrors('cart');

        $this->assertDatabaseCount('cart_items', 0);
    }

    public function test_cart_reprices_from_current_variant_prices_and_flags_stock_issues(): void
    {
        $variant = $this->variant(['price' => 2500, 'stock' => 5]);

        $this->post('/cart', ['variant_id' => $variant->id, 'quantity' => 3]);

        $variant->update(['price' => 3000, 'stock' => 2]);

        $this->get('/cart')->assertInertia(fn (Assert $page) => $page
            ->component('Cart')
            ->where('cart.has_issues', true)
            ->where('cart.items.0.unit_price', 3000)
            ->where('cart.items.0.line_total', 9000)
            ->where('cart.items.0.available', false)
            ->where('cart.items.0.issue', 'insufficient_stock')
            ->where('cart.items.0.issue_message', 'Only 2 left in stock — lower the quantity to continue.')
            ->where('cart.subtotal', 9000));
    }

    public function test_cart_flags_variants_that_become_unavailable(): void
    {
        $variant = $this->variant();

        $this->post('/cart', ['variant_id' => $variant->id, 'quantity' => 1]);

        $variant->update(['is_active' => false]);

        $this->get('/cart')->assertInertia(fn (Assert $page) => $page
            ->where('cart.has_issues', true)
            ->where('cart.items.0.issue', 'unavailable'));
    }

    public function test_guests_cannot_modify_items_in_another_carts(): void
    {
        $variant = $this->variant();
        $otherCart = Cart::query()->create(['guest_token' => (string) Str::uuid()]);
        $otherItem = $otherCart->items()->create([
            'product_variant_id' => $variant->id,
            'quantity' => 1,
        ]);

        $this->patch("/cart/items/{$otherItem->id}", ['quantity' => 2])->assertNotFound();
        $this->delete("/cart/items/{$otherItem->id}")->assertNotFound();

        $this->assertDatabaseHas('cart_items', ['id' => $otherItem->id, 'quantity' => 1]);
    }

    public function test_signed_in_customer_has_a_persistent_cart(): void
    {
        $variant = $this->variant();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/cart', ['variant_id' => $variant->id, 'quantity' => 2])
            ->assertSessionHasNoErrors();

        $cart = Cart::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertNull($cart->guest_token);
        $this->assertDatabaseHas('cart_items', [
            'cart_id' => $cart->id,
            'product_variant_id' => $variant->id,
            'quantity' => 2,
        ]);

        $this->actingAs($user)
            ->get('/cart')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cart')
                ->where('cart.count', 2)
                ->where('cart.items.0.quantity', 2));

        $this->actingAs($user)
            ->delete('/cart')
            ->assertSessionHas('success', 'Cart cleared.');

        $this->assertDatabaseCount('cart_items', 0);
    }

    public function test_guest_cart_is_merged_into_the_customer_cart_on_login(): void
    {
        $shared = $this->variant(['stock' => 6]);
        $guestOnly = $this->variant(['stock' => 4]);
        $user = User::factory()->create(['password' => 'Circuit2026']);

        $userCart = Cart::query()->create(['user_id' => $user->id]);
        $userCart->items()->create(['product_variant_id' => $shared->id, 'quantity' => 4]);

        $guestToken = (string) Str::uuid();
        $guestCart = Cart::query()->create(['guest_token' => $guestToken]);
        $guestCart->items()->create(['product_variant_id' => $shared->id, 'quantity' => 4]);
        $guestCart->items()->create(['product_variant_id' => $guestOnly->id, 'quantity' => 3]);

        $this->withSession(['cart_token' => $guestToken])
            ->post('/login', ['email' => $user->email, 'password' => 'Circuit2026'])
            ->assertRedirect('/account');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseMissing('carts', ['id' => $guestCart->id]);

        // 4 + 4 = 8 capped at the 6 available in stock.
        $this->assertDatabaseHas('cart_items', [
            'cart_id' => $userCart->id,
            'product_variant_id' => $shared->id,
            'quantity' => 6,
        ]);
        $this->assertDatabaseHas('cart_items', [
            'cart_id' => $userCart->id,
            'product_variant_id' => $guestOnly->id,
            'quantity' => 3,
        ]);
        $this->assertDatabaseCount('carts', 1);
        $this->assertDatabaseCount('cart_items', 2);
    }

    public function test_guest_cart_is_merged_into_the_new_customer_cart_on_registration(): void
    {
        Notification::fake();

        $variant = $this->variant(['stock' => 5]);
        $guestToken = (string) Str::uuid();
        $guestCart = Cart::query()->create(['guest_token' => $guestToken]);
        $guestCart->items()->create(['product_variant_id' => $variant->id, 'quantity' => 2]);

        $this->withSession(['cart_token' => $guestToken])
            ->post('/register', [
                'name' => 'Amina Otieno',
                'email' => 'amina@example.com',
                'password' => 'Circuit2026',
                'password_confirmation' => 'Circuit2026',
            ])
            ->assertRedirect('/account');

        $user = User::query()->where('email', 'amina@example.com')->firstOrFail();
        $cart = Cart::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertDatabaseMissing('carts', ['id' => $guestCart->id]);
        $this->assertDatabaseHas('cart_items', [
            'cart_id' => $cart->id,
            'product_variant_id' => $variant->id,
            'quantity' => 2,
        ]);
    }

    public function test_guest_merge_skips_unavailable_items(): void
    {
        $available = $this->variant(['stock' => 5]);
        $unavailable = $this->variant(['stock' => 5]);
        $user = User::factory()->create(['password' => 'Circuit2026']);

        $guestToken = (string) Str::uuid();
        $guestCart = Cart::query()->create(['guest_token' => $guestToken]);
        $guestCart->items()->create(['product_variant_id' => $available->id, 'quantity' => 1]);
        $guestCart->items()->create(['product_variant_id' => $unavailable->id, 'quantity' => 1]);

        $unavailable->update(['is_active' => false]);

        $this->withSession(['cart_token' => $guestToken])
            ->post('/login', ['email' => $user->email, 'password' => 'Circuit2026']);

        $cart = Cart::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertDatabaseHas('cart_items', [
            'cart_id' => $cart->id,
            'product_variant_id' => $available->id,
            'quantity' => 1,
        ]);
        $this->assertDatabaseMissing('cart_items', [
            'cart_id' => $cart->id,
            'product_variant_id' => $unavailable->id,
        ]);
        $this->assertDatabaseMissing('carts', ['id' => $guestCart->id]);
    }

    public function test_cart_page_renders_empty_state_for_guests_without_a_cart(): void
    {
        $this->get('/cart')->assertInertia(fn (Assert $page) => $page
            ->component('Cart')
            ->where('cart.count', 0)
            ->where('cart.items', [])
            ->where('cart.has_issues', false)
            ->where('cart.subtotal', 0)
            ->where('cart.subtotal_label', 'KES 0'));
    }
}
