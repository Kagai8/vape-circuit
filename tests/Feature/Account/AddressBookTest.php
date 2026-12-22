<?php

namespace Tests\Feature\Account;

use App\Models\Address;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AddressBookTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'label' => 'Home',
            'name' => 'Wanjiku Njoroge',
            'phone' => '0712 345 678',
            'address_line1' => '12 Waiyaki Way',
            'address_line2' => 'Apt 4B',
            'area' => 'Westlands',
            'city' => 'Nairobi',
            'postal_code' => '00100',
            'delivery_notes' => 'Call on arrival',
            'is_default' => false,
        ], $overrides);
    }

    private function makeVariant(): ProductVariant
    {
        $product = Product::factory()->withoutDefaultVariant()->create();

        return $product->variants()->create([
            'name' => 'Menthol 20mg',
            'sku' => 'VC-ADDR-1',
            'price' => 2500,
            'compare_at_price' => null,
            'stock' => 5,
            'is_active' => true,
            'option_signature' => '',
            'position' => 0,
        ]);
    }

    public function test_guests_are_redirected_away_from_the_address_book(): void
    {
        $this->get('/account/addresses')->assertRedirect('/login');
        $this->get('/account/addresses/create')->assertRedirect('/login');
        $this->post('/account/addresses', $this->payload())->assertRedirect('/login');
    }

    public function test_customer_can_manage_addresses_and_keep_exactly_one_default(): void
    {
        $user = User::factory()->create(['name' => 'Wanjiku Njoroge']);

        $this->actingAs($user)
            ->get('/account/addresses/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('account/addresses/form')
                ->where('address', null)
                ->where('defaults.label', 'Home')
                ->where('defaults.name', 'Wanjiku Njoroge')
                ->where('defaults.city', 'Nairobi')
                ->where('defaults.is_default', true));

        // The first address is always the default, even if the box was unticked.
        $this->actingAs($user)
            ->post('/account/addresses', $this->payload(['is_default' => false]))
            ->assertRedirect('/account/addresses')
            ->assertSessionHas('success', 'Address "Home" added.');

        $home = Address::query()->where('user_id', $user->id)->sole();
        $this->assertTrue($home->is_default);
        $this->assertSame('+254712345678', $home->phone);

        $this->actingAs($user)
            ->post('/account/addresses', $this->payload([
                'label' => 'Office',
                'address_line1' => 'Westlands Business Park',
                'is_default' => false,
            ]))
            ->assertRedirect('/account/addresses')
            ->assertSessionHas('success', 'Address "Office" added.');

        $office = Address::query()->where('label', 'Office')->sole();
        $this->assertFalse($office->is_default);
        $this->assertTrue($home->fresh()->is_default);

        // Editing the office address as default swaps the default flag.
        $this->actingAs($user)
            ->put("/account/addresses/{$office->id}", $this->payload([
                'label' => 'Office',
                'address_line1' => 'Westlands Business Park',
                'phone' => '+254 711 222 333',
                'is_default' => true,
            ]))
            ->assertRedirect('/account/addresses')
            ->assertSessionHas('success', 'Address "Office" updated.');

        $office->refresh();
        $this->assertTrue($office->is_default);
        $this->assertSame('+254711222333', $office->phone);
        $this->assertFalse($home->fresh()->is_default);

        // Editing the current default keeps it default even with the flag off.
        $this->actingAs($user)
            ->put("/account/addresses/{$office->id}", $this->payload([
                'label' => 'Office',
                'address_line1' => 'Westlands Business Park, 2nd Floor',
                'address_line2' => '',
                'is_default' => false,
            ]))
            ->assertRedirect('/account/addresses');

        $this->assertTrue($office->fresh()->is_default);

        $this->actingAs($user)
            ->from('/account/addresses')
            ->post("/account/addresses/{$home->id}/default")
            ->assertRedirect('/account/addresses')
            ->assertSessionHas('success', 'Default delivery address set to "Home".');

        $this->assertTrue($home->fresh()->is_default);
        $this->assertFalse($office->fresh()->is_default);

        // Deleting the default promotes the remaining most recently updated address.
        $this->actingAs($user)
            ->delete("/account/addresses/{$home->id}")
            ->assertRedirect('/account/addresses')
            ->assertSessionHas('success', 'Address "Home" deleted. "Office" is now your default address.');

        $this->assertDatabaseMissing('addresses', ['id' => $home->id]);
        $this->assertTrue($office->fresh()->is_default);

        $this->actingAs($user)
            ->get('/account/addresses')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('account/addresses/index')
                ->has('addresses', 1)
                ->where('addresses.0.id', $office->id)
                ->where('addresses.0.is_default', true)
                ->where('addresses.0.edit_url', url("/account/addresses/{$office->id}/edit"))
                ->where('addresses.0.update_url', url("/account/addresses/{$office->id}"))
                ->where('addresses.0.formatted', 'Westlands Business Park, 2nd Floor, Westlands, Nairobi, 00100'));
    }

    public function test_address_validation_rejects_bad_phone_and_postal_code(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/account/addresses/create')
            ->post('/account/addresses', $this->payload([
                'phone' => '12345',
                'postal_code' => 'ABC',
                'address_line1' => 'X',
                'label' => '',
            ]))
            ->assertRedirect('/account/addresses/create')
            ->assertSessionHasErrors(['label', 'phone', 'address_line1', 'postal_code']);

        $this->assertSame(0, $user->addresses()->count());
    }

    public function test_customers_cannot_view_edit_default_or_delete_another_customers_address(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $address = $owner->addresses()->create([
            'label' => 'Home',
            'name' => 'Owner Name',
            'phone' => '+254712345678',
            'address_line1' => '12 Waiyaki Way',
            'city' => 'Nairobi',
            'is_default' => true,
        ]);

        $intruderAddress = $intruder->addresses()->create([
            'label' => 'Mine',
            'name' => 'Intruder Name',
            'phone' => '+254700000000',
            'address_line1' => '1 Other Road',
            'city' => 'Nairobi',
            'is_default' => true,
        ]);

        $this->actingAs($intruder)->get("/account/addresses/{$address->id}/edit")->assertForbidden();
        $this->actingAs($intruder)
            ->put("/account/addresses/{$address->id}", $this->payload(['label' => 'Hijacked']))
            ->assertForbidden();
        $this->actingAs($intruder)
            ->post("/account/addresses/{$address->id}/default")
            ->assertForbidden();
        $this->actingAs($intruder)
            ->delete("/account/addresses/{$address->id}")
            ->assertForbidden();

        $address->refresh();
        $this->assertSame('Home', $address->label);
        $this->assertTrue($address->is_default);
        $this->assertSame($owner->id, $address->user_id);

        $this->actingAs($intruder)
            ->get('/account/addresses')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('account/addresses/index')
                ->has('addresses', 1)
                ->where('addresses.0.id', $intruderAddress->id)
                ->where('addresses.0.label', 'Mine'));
    }

    public function test_checkout_prefills_the_default_saved_address_for_signed_in_customers(): void
    {
        $user = User::factory()->create([
            'name' => 'Wanjiku Njoroge',
            'email' => 'wanjiku@example.com',
        ]);

        $user->addresses()->create([
            'label' => 'Old',
            'name' => 'Old Name',
            'phone' => '+254700000001',
            'address_line1' => 'Old Place',
            'city' => 'Nakuru',
            'is_default' => false,
        ]);

        $user->addresses()->create([
            'label' => 'Home',
            'name' => 'Wanjiku N.',
            'phone' => '+254712345678',
            'address_line1' => '12 Waiyaki Way',
            'address_line2' => 'Apt 4B',
            'area' => 'Westlands',
            'city' => 'Nairobi',
            'postal_code' => '00100',
            'delivery_notes' => 'Call on arrival',
            'is_default' => true,
        ]);

        $variant = $this->makeVariant();
        $this->actingAs($user)
            ->post('/cart', ['variant_id' => $variant->id, 'quantity' => 1])
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get('/checkout')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Checkout')
                ->where('defaults.customer_name', 'Wanjiku N.')
                ->where('defaults.customer_email', 'wanjiku@example.com')
                ->where('defaults.customer_phone', '+254712345678')
                ->where('defaults.address_line1', '12 Waiyaki Way')
                ->where('defaults.address_line2', 'Apt 4B')
                ->where('defaults.area', 'Westlands')
                ->where('defaults.city', 'Nairobi')
                ->where('defaults.postal_code', '00100')
                ->where('defaults.delivery_notes', 'Call on arrival')
                ->where('defaults.has_saved_address', true));
    }
}
