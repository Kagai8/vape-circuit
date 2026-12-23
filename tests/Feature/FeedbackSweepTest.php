<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use App\Services\Settings\StoreSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FeedbackSweepTest extends TestCase
{
    use RefreshDatabase;

    private int $skuCounter = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['name' => 'Sweep Admin']);
        $admin->assignRole('admin');

        return $admin;
    }

    private function staff(): User
    {
        $staff = User::factory()->create(['name' => 'Sweep Staff']);
        $staff->assignRole('staff');

        return $staff;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function variant(array $overrides = []): ProductVariant
    {
        $product = Product::factory()->withoutDefaultVariant()->create();
        $this->skuCounter++;

        return $product->variants()->create(array_merge([
            'name' => 'Menthol 20mg',
            'sku' => 'VC-SWP-'.$this->skuCounter,
            'price' => 2500,
            'compare_at_price' => null,
            'stock' => 5,
            'is_active' => true,
            'option_signature' => '',
            'position' => 0,
        ], $overrides));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'idempotency_key' => (string) Str::uuid(),
            'delivery_method' => 'delivery',
            'payment_method' => 'cod',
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

    private function addToGuestCart(ProductVariant $variant, int $quantity = 1): void
    {
        $this->post('/cart', ['variant_id' => $variant->id, 'quantity' => $quantity])
            ->assertSessionHasNoErrors();
    }

    public function test_guest_cash_on_delivery_checkout_creates_customer_and_confirms_immediately(): void
    {
        $variant = $this->variant(['stock' => 5]);
        $this->addToGuestCart($variant, 2);

        $response = $this->post('/checkout', $this->payload());
        $response->assertSessionHasNoErrors();
        $this->assertStringContainsString('/orders/', (string) $response->headers->get('Location'));

        $order = Order::query()->sole();
        $this->assertSame(Order::STATUS_PROCESSING, $order->status);
        $this->assertSame(Order::PAYMENT_COD, $order->payment_method);
        $this->assertNull($order->stock_reserved_until);
        $this->assertNotNull($order->stock_confirmed_at);
        $this->assertSame(3, $variant->fresh()->stock);

        $customer = Customer::query()->where('email', 'wanjiku@example.com')->sole();
        $this->assertSame('Wanjiku Njoroge', $customer->name);
        $this->assertSame($customer->id, $order->fresh()->customer_id);

        $payment = Payment::query()->where('order_id', $order->id)->sole();
        $this->assertSame('cod', $payment->provider);
        $this->assertSame('cash_on_delivery', $payment->channel);
        $this->assertSame('COD-'.$order->order_number, $payment->reference);
        $this->assertSame(Payment::STATUS_PENDING, $payment->status);

        $this->get($response->headers->get('Location'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OrderConfirmation')
                ->where('order.status', 'processing')
                ->where('order.payment.method_label', 'Cash on delivery')
                ->where('order.payment.provider', 'cod'));
    }

    public function test_cod_can_be_disabled_from_settings(): void
    {
        app(StoreSettings::class)->set('payments.cod.enabled', false);
        $variant = $this->variant();
        $this->addToGuestCart($variant);

        $this->post('/checkout', $this->payload())
            ->assertSessionHasErrors('payment_method');

        $this->assertDatabaseCount('orders', 0);

        $this->get('/checkout')->assertInertia(fn (Assert $page) => $page
            ->component('Checkout')
            ->where('payment_options.cod_enabled', false));
    }

    public function test_delivery_can_be_disabled_and_pickup_still_works(): void
    {
        app(StoreSettings::class)->set('delivery.enabled', false);
        $variant = $this->variant();
        $this->addToGuestCart($variant);

        $this->get('/checkout')->assertInertia(fn (Assert $page) => $page
            ->component('Checkout')
            ->where('delivery_options.enabled', false));

        $this->post('/checkout', $this->payload())
            ->assertSessionHasErrors('delivery_method');

        $response = $this->post('/checkout', $this->payload([
            'delivery_method' => 'pickup',
            'address_line1' => '',
            'address_line2' => '',
            'area' => '',
            'city' => '',
            'postal_code' => '',
            'idempotency_key' => (string) Str::uuid(),
        ]));
        $response->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame(Order::METHOD_PICKUP, $order->delivery_method);
    }

    private function placeCodOrder(): Order
    {
        $variant = $this->variant();
        $this->addToGuestCart($variant);
        $this->post('/checkout', $this->payload())->assertSessionHasNoErrors();

        return Order::query()->sole();
    }

    public function test_public_tracking_lookup_supports_either_mode(): void
    {
        $order = $this->placeCodOrder();

        $this->get('/track?order_number='.$order->order_number.'&lookup=wanjiku@example.com')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Track')
                ->where('mode', 'either')
                ->where('error', null)
                ->where('result.order_number', $order->order_number)
                ->where('result.status', 'processing'));

        $this->get('/track?order_number='.$order->order_number.'&lookup=0712345678')
            ->assertInertia(fn (Assert $page) => $page
                ->where('error', null)
                ->where('result.order_number', $order->order_number));

        $this->get('/track?order_number='.$order->order_number.'&lookup=someone@example.com')
            ->assertInertia(fn (Assert $page) => $page
                ->where('error', 'We could not match those details to an order. Check the order number and contact details and try again.')
                ->where('result', null));
    }

    public function test_public_tracking_email_mode_rejects_phone_lookup(): void
    {
        app(StoreSettings::class)->set('tracking.lookup', 'email');
        $order = $this->placeCodOrder();

        $this->get('/track?order_number='.$order->order_number.'&lookup=wanjiku@example.com')
            ->assertInertia(fn (Assert $page) => $page
                ->where('mode', 'email')
                ->where('error', null)
                ->where('result.order_number', $order->order_number));

        $this->get('/track?order_number='.$order->order_number.'&lookup=0712345678')
            ->assertInertia(fn (Assert $page) => $page
                ->where('error', 'We could not match those details to an order. Check the order number and contact details and try again.')
                ->where('result', null));
    }

    public function test_public_tracking_phone_mode_requires_phone_lookup(): void
    {
        app(StoreSettings::class)->set('tracking.lookup', 'phone');
        $order = $this->placeCodOrder();

        $this->get('/track?order_number='.$order->order_number.'&lookup=0712345678')
            ->assertInertia(fn (Assert $page) => $page
                ->where('mode', 'phone')
                ->where('error', null)
                ->where('result.order_number', $order->order_number));

        $this->get('/track?order_number='.$order->order_number.'&lookup=wanjiku@example.com')
            ->assertInertia(fn (Assert $page) => $page
                ->where('error', 'We could not match those details to an order. Check the order number and contact details and try again.')
                ->where('result', null));
    }

    public function test_html_sitemap_and_shop_payload_include_quick_add_variants(): void
    {
        $variant = $this->variant();
        $product = $variant->product;

        $this->get('/sitemap')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Sitemap')
                ->has('products')
                ->has('categories'));

        $this->get('/shop')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Shop')
                ->where('products.data.0.slug', $product->slug)
                ->has('products.data.0.quick_add_variants', 1)
                ->where('products.data.0.quick_add_variants.0.id', $variant->id)
                ->where('products.data.0.quick_add_variants.0.stock', 5));
    }

    public function test_admin_can_upload_several_product_images_and_pick_primary(): void
    {
        $admin = $this->admin();
        $product = Product::factory()->create();

        $this->actingAs($admin)
            ->post("/admin/products/{$product->id}/images", [
                'images' => [
                    UploadedFile::fake()->image('front.jpg', 900, 900),
                    UploadedFile::fake()->image('side.jpg', 900, 900),
                    UploadedFile::fake()->image('box.jpg', 900, 900),
                ],
                'alt_text' => 'Nebula pod kit',
                'primary_index' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', '3 images uploaded.');

        $images = $product->images()->reorder()->orderBy('position')->get();
        $this->assertCount(3, $images);
        $this->assertSame([0, 1, 2], $images->pluck('position')->all());
        $this->assertSame([false, true, false], $images->pluck('is_primary')->map(fn ($value): bool => (bool) $value)->all());
        $this->assertSame('Nebula pod kit', $images->first()->alt_text);

        // Legacy single image endpoint still requires alt text.
        $this->actingAs($admin)
            ->post("/admin/products/{$product->id}/images", [
                'image' => UploadedFile::fake()->image('single.jpg', 700, 700),
                'alt_text' => '',
            ])
            ->assertSessionHasErrors('alt_text');

        $this->actingAs($admin)
            ->post("/admin/products/{$product->id}/images", [
                'image' => UploadedFile::fake()->image('single.jpg', 700, 700),
                'alt_text' => 'Single image',
            ])
            ->assertSessionHas('success', 'Image uploaded.');

        $this->assertSame(4, ProductImage::query()->where('product_id', $product->id)->count());
    }

    public function test_stock_page_adjusts_stock_and_reports_page_summarises_sales(): void
    {
        $admin = $this->admin();
        $variant = $this->variant(['stock' => 5, 'low_stock_threshold' => 5]);

        $this->actingAs($admin)
            ->get('/admin/stock')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/stock/index')
                ->where('summary.low', 1)
                ->has('variants.data', 1));

        $this->actingAs($admin)
            ->post("/admin/variants/{$variant->id}/stock", [
                'delta' => -2,
                'note' => 'Damaged in transit',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', "Stock for {$variant->sku} adjusted to 3.");

        $this->assertSame(3, $variant->fresh()->stock);
        $movement = StockMovement::query()->where('product_variant_id', $variant->id)->sole();
        $this->assertSame(-2, (int) $movement->quantity);
        $this->assertSame('manual', $movement->reason);

        $this->actingAs($admin)
            ->post("/admin/variants/{$variant->id}/stock", ['delta' => -10])
            ->assertSessionHasErrors('delta');
        $this->assertSame(3, $variant->fresh()->stock);

        // Create a COD order so reports have data.
        $this->addToGuestCart($variant, 1);
        $this->post('/checkout', $this->payload())->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->get('/admin/reports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/reports/index')
                ->where('summary.orders', 1)
                ->where('summary.paid_orders', 0)
                ->has('statusBreakdown')
                ->has('paymentBreakdown')
                ->has('lowStock'));
    }

    public function test_admin_tables_export_excel_pdf_and_csv_with_permissions(): void
    {
        $admin = $this->admin();
        $staff = $this->staff();
        $variant = $this->variant();
        $this->addToGuestCart($variant);
        $this->post('/checkout', $this->payload())->assertSessionHasNoErrors();

        $csv = $this->actingAs($admin)->get('/admin/exports/orders?format=csv');
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment;', (string) $csv->headers->get('Content-Disposition'));
        $this->assertStringContainsString('Order,Placed,Customer', $csv->getContent());

        $xlsx = $this->actingAs($admin)->get('/admin/exports/orders?format=xlsx');
        $xlsx->assertOk();
        $this->assertStringStartsWith('PK', $xlsx->streamedContent());

        $pdf = $this->actingAs($admin)->get('/admin/exports/orders?format=pdf');
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        foreach (['products', 'stock', 'categories', 'attributes', 'customers', 'enquiries', 'activity', 'pages', 'sms', 'reports'] as $table) {
            $this->actingAs($admin)->get("/admin/exports/{$table}?format=csv")->assertOk();
        }

        $this->actingAs($staff)->get('/admin/exports/orders?format=csv')->assertOk();
        $this->actingAs($staff)->get('/admin/exports/staff?format=csv')->assertForbidden();
        $this->actingAs($staff)->get('/admin/exports/activity?format=csv')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->get('/admin/exports/orders?format=csv')->assertRedirect('/login');
        $this->actingAs($admin)->get('/admin/exports/does-not-exist?format=csv')->assertNotFound();
    }

    public function test_admin_orders_list_exposes_quick_action_modal_payload_and_supports_bulk_cancel(): void
    {
        $admin = $this->admin();
        $variant = $this->variant(['stock' => 5]);
        $this->addToGuestCart($variant, 2);
        $this->post('/checkout', $this->payload())->assertSessionHasNoErrors();
        $order = Order::query()->sole();

        $this->actingAs($admin)
            ->get('/admin/orders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/orders/index')
                ->where('orders.data.0.order_number', $order->order_number)
                ->where('orders.data.0.is_pickup', false)
                ->where('orders.data.0.payment_method_label', 'Cash on delivery')
                ->where('orders.data.0.delivery.destination', '12 Waiyaki Way, Apt 4B, Westlands, Nairobi, Kenya')
                ->where('orders.data.0.actions.can_cancel', true)
                ->where('orders.data.0.actions.targets.0.value', 'dispatched')
                ->has('orders.data.0.actions.targets', 1));

        // Deliver a COD order: payment settles and delivered email/status applies.
        $this->actingAs($admin)
            ->patch(route('admin.orders.status', ['order' => $order->order_number]), [
                'status' => 'dispatched',
                'courier_name' => 'Speedline Riders',
                'tracking_reference' => 'TRK-123',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->patch(route('admin.orders.status', ['order' => $order->order_number]), [
                'status' => 'delivered',
                'delivered_to' => 'Wanjiku N.',
            ])
            ->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame(Order::STATUS_DELIVERED, $order->status);
        $this->assertNotNull($order->paid_at);
        $payment = Payment::query()->where('order_id', $order->id)->sole();
        $this->assertSame(Payment::STATUS_SUCCESSFUL, $payment->status);

        // Bulk cancel a second order.
        $variant2 = $this->variant(['stock' => 4]);
        $this->addToGuestCart($variant2, 1);
        $this->post('/checkout', $this->payload([
            'customer_email' => 'second@example.com',
            'idempotency_key' => (string) Str::uuid(),
        ]))->assertSessionHasNoErrors();
        $second = Order::query()->where('customer_email', 'second@example.com')->sole();

        $this->actingAs($admin)
            ->post('/admin/orders/bulk', [
                'action' => 'cancelled',
                'order_numbers' => [$second->order_number],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame(Order::STATUS_CANCELLED, $second->fresh()->status);
        $this->assertSame(4, $variant2->fresh()->stock);
    }

    public function test_auth_emails_use_branded_layout(): void
    {
        $user = User::factory()->create(['name' => 'Amina']);

        $verify = (new VerifyEmailNotification)->toMail($user)->render();
        $this->assertStringContainsString('Vape Circuit', $verify);
        $this->assertStringContainsString('Confirm your email address', $verify);
        $this->assertStringContainsString('/email/verify/', $verify);

        $reset = (new ResetPasswordNotification('test-token'))->toMail($user)->render();
        $this->assertStringContainsString('Vape Circuit', $reset);
        $this->assertStringContainsString('Reset your password', $reset);
        $this->assertStringContainsString('/reset-password/test-token', $reset);
    }
}
