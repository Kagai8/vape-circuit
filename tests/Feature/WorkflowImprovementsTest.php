<?php

namespace Tests\Feature;

use App\Jobs\SendSmsCampaignBatch;
use App\Mail\OrderReceivedMail;
use App\Mail\Orders\OrderStatusUpdateMail;
use App\Mail\Payments\PaymentConfirmedMail;
use App\Mail\SmokeTestMail;
use App\Models\AdminActivityLog;
use App\Models\HomepageSection;
use App\Models\Order;
use App\Models\OrderCommunication;
use App\Models\Page;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SmsCampaign;
use App\Models\SmsMessage;
use App\Models\SmsOptOut;
use App\Models\SmsTemplate;
use App\Models\User;
use App\Services\Orders\OrderCommunicationService;
use App\Services\Settings\StoreSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WorkflowImprovementsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create([
            'name' => 'Admin Owner',
            'email' => 'admin@vape.test',
        ]);
        $this->admin->assignRole('admin');
    }

    protected function tearDown(): void
    {
        Route::getRoutes()->refreshNameLookups();
        Route::getRoutes()->refreshActionLookups();

        parent::tearDown();
    }

    public function test_customers_index_show_notes_and_resend_receipt(): void
    {
        Mail::fake();

        $jane = User::factory()->create([
            'name' => 'Jane Account',
            'email' => 'jane@example.com',
        ]);

        $paid = Order::factory()->paid()->create([
            'customer_name' => 'Jane Wanjiku',
            'customer_email' => 'jane@example.com',
            'customer_phone' => '+254712345678',
            'subtotal' => 1500,
            'delivery_fee' => 0,
            'total' => 1500,
            'placed_at' => now()->subDays(2),
        ]);
        $pending = Order::factory()->create([
            'customer_name' => 'Jane Wanjiku',
            'customer_email' => 'jane@example.com',
            'customer_phone' => '+254712345678',
            'subtotal' => 900,
            'delivery_fee' => 0,
            'total' => 900,
            'placed_at' => now(),
        ]);
        Order::factory()->paid()->create([
            'customer_name' => 'Peter Otieno',
            'customer_email' => 'peter@example.com',
            'customer_phone' => '+254799000111',
        ]);

        $this->actingAs($this->admin)
            ->get('/admin/customers?q=Jane')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/customers/index')
                ->where('filters.q', 'Jane')
                ->where('customers.total', 1)
                ->where('customers.data.0.email', 'jane@example.com')
                ->where('customers.data.0.orders_count', 2)
                ->where('customers.data.0.lifetime_value', fn ($value): bool => abs((float) $value - 1500.0) < 0.01)
                ->where('customers.data.0.has_account', true));

        $this->actingAs($this->admin)
            ->get(route('admin.customers.show', ['customer' => 'jane@example.com']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/customers/show')
                ->where('customer.email', 'jane@example.com')
                ->where('customer.orders_count', 2)
                ->where('customer.lifetime_value', fn ($value): bool => abs((float) $value - 1500.0) < 0.01)
                ->where('customer.has_account', true)
                ->where('can_manage', true)
                ->has('orders', 2)
                ->has('notes', 0));

        $this->actingAs($this->admin)
            ->from(route('admin.customers.show', ['customer' => 'jane@example.com']))
            ->post(route('admin.customers.notes.store', ['customer' => 'jane@example.com']), [
                'body' => 'Prefers pickup after 5pm.',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Customer note saved.');

        $this->assertDatabaseHas('customer_notes', [
            'customer_email' => 'jane@example.com',
            'author_id' => $this->admin->id,
            'body' => 'Prefers pickup after 5pm.',
        ]);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'customer.note_added']);

        $this->actingAs($this->admin)
            ->get(route('admin.customers.show', ['customer' => 'jane@example.com']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('notes', 1)
                ->where('notes.0.body', 'Prefers pickup after 5pm.')
                ->where('notes.0.author', 'Admin Owner'));

        $this->actingAs($this->admin)
            ->from(route('admin.customers.show', ['customer' => 'jane@example.com']))
            ->post(route('admin.customers.resend-receipt', ['customer' => 'jane@example.com']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        Mail::assertQueued(OrderReceivedMail::class, fn (OrderReceivedMail $mail): bool => $mail->hasTo('jane@example.com'));
        $this->assertDatabaseHas('order_communications', [
            'order_id' => $pending->id,
            'channel' => 'email',
            'kind' => 'order_received',
            'recipient' => 'jane@example.com',
            'status' => 'queued',
        ]);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'customer.receipt_resent']);
        $this->assertNotNull($jane->id);
        $this->assertNotNull($paid->id);
    }

    public function test_manual_order_creation_records_payment_links_customer_and_packing_slip(): void
    {
        Mail::fake();
        Queue::fake();

        $product = Product::factory()->create(['name' => 'Nova Pod Kit']);
        $variant = $product->variants()->firstOrFail();
        ProductVariant::query()->whereKey($variant->id)->update(['price' => 2500, 'stock' => 10]);
        $variant->refresh();

        $buyer = User::factory()->create(['name' => 'Buyer Account', 'email' => 'buyer@example.com']);

        $this->actingAs($this->admin)
            ->get(route('admin.orders.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/orders/create')
                ->has('variants', 1)
                ->where('variants.0.id', $variant->id));

        $this->actingAs($this->admin)
            ->post(route('admin.orders.store'), [
                'customer_name' => 'Manual Buyer',
                'customer_email' => 'buyer@example.com',
                'customer_phone' => '0712345678',
                'delivery_method' => 'pickup',
                'delivery_notes' => 'Call on arrival',
                'items' => [
                    ['variant_id' => $variant->id, 'quantity' => 2],
                ],
                'payment_mode' => 'unpaid',
                'notify_customer' => false,
            ])
            ->assertSessionHasNoErrors();

        $order = Order::query()->where('customer_email', 'buyer@example.com')->firstOrFail();

        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->status);
        $this->assertSame(Order::METHOD_PICKUP, $order->delivery_method);
        $this->assertEquals(5000.0, (float) $order->subtotal);
        $this->assertEquals(5000.0, (float) $order->total);
        $this->assertEquals(0.0, (float) $order->delivery_fee);
        $this->assertSame($buyer->id, $order->user_id);
        $this->assertSame(8, (int) $variant->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_variant_id' => $variant->id,
            'reason' => 'manual_order',
            'quantity' => -2,
            'stock_after' => 8,
        ]);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'order.manual_created']);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => Order::STATUS_PENDING_PAYMENT]);

        $this->actingAs($this->admin)
            ->get(route('admin.orders.show', ['order' => $order->order_number]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/orders/show')
                ->where('actions.can_record_manual_payment', true)
                ->where('actions.can_link_customer', false)
                ->where('actions.customer_url', route('admin.customers.show', ['customer' => 'buyer@example.com'])));

        Mail::fake();

        $this->actingAs($this->admin)
            ->post(route('admin.orders.manual-payment', ['order' => $order->order_number]), [
                'amount' => 5000,
                'method' => 'mpesa',
                'reference' => 'MPESA-TEST-1',
                'note' => 'Paid on WhatsApp',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame(Order::STATUS_PAID, $order->status);
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'provider' => 'manual',
            'channel' => 'mpesa',
            'reference' => 'MPESA-TEST-1',
            'status' => Payment::STATUS_SUCCESSFUL,
        ]);
        $this->assertDatabaseHas('order_communications', [
            'order_id' => $order->id,
            'channel' => 'email',
            'kind' => 'payment_confirmed',
        ]);
        Mail::assertQueued(PaymentConfirmedMail::class, fn (PaymentConfirmedMail $mail): bool => $mail->hasTo('buyer@example.com'));
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'order.manual_payment_recorded']);

        $guestOrder = Order::factory()->paid()->create([
            'customer_email' => 'guest@example.com',
            'customer_name' => 'Guest Buyer',
            'user_id' => null,
        ]);
        $guestAccount = User::factory()->create([
            'name' => 'Guest Account',
            'email' => 'guest@example.com',
        ]);

        $this->actingAs($this->admin)
            ->from(route('admin.orders.show', ['order' => $guestOrder->order_number]))
            ->post(route('admin.orders.link-customer', ['order' => $guestOrder->order_number]), [
                'email' => 'guest@example.com',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame($guestAccount->id, $guestOrder->fresh()->user_id);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'order.customer_linked']);

        $otherOrder = Order::factory()->create([
            'customer_email' => 'nobody@example.com',
            'user_id' => null,
        ]);

        $this->actingAs($this->admin)
            ->from(route('admin.orders.show', ['order' => $otherOrder->order_number]))
            ->post(route('admin.orders.link-customer', ['order' => $otherOrder->order_number]), [
                'email' => 'missing@example.com',
            ])
            ->assertSessionHas('error', fn ($message): bool => str_contains((string) $message, 'No registered account uses'));

        $this->assertNull($otherOrder->fresh()->user_id);

        $this->actingAs($this->admin)
            ->get(route('admin.orders.packing-slip', ['order' => $order->order_number]))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee('Manual Buyer')
            ->assertSee($variant->sku)
            ->assertSee('Customer pickup');
    }

    public function test_fulfilment_queue_filters_bulk_update_and_packing_slip(): void
    {
        Mail::fake();
        Queue::fake();

        $a = Order::factory()->paid()->create();
        $b = Order::factory()->paid()->create();
        $c = Order::factory()->create(['status' => Order::STATUS_PROCESSING]);
        $e = Order::factory()->create();

        $this->actingAs($this->admin)
            ->get('/admin/orders?queue=to_pack')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/orders/index')
                ->where('filters.queue', 'to_pack')
                ->where('orders.total', 2)
                ->where('queues', function ($queues): bool {
                    $match = collect($queues)->firstWhere('value', 'to_pack');

                    return $match !== null && $match['count'] === 2 && $match['label'] === 'Awaiting packing';
                }));

        $this->actingAs($this->admin)
            ->from('/admin/orders?queue=to_pack')
            ->post(route('admin.orders.bulk'), [
                'order_numbers' => [$a->order_number, $b->order_number],
                'action' => 'processing',
                'note' => 'Packed',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Updated 2 orders to Processing.');

        $this->assertSame(Order::STATUS_PROCESSING, $a->fresh()->status);
        $this->assertSame(Order::STATUS_PROCESSING, $b->fresh()->status);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'order.bulk_updated']);

        $this->actingAs($this->admin)
            ->from('/admin/orders')
            ->post(route('admin.orders.bulk'), [
                'order_numbers' => [$a->order_number, $e->order_number],
                'action' => 'dispatched',
                'note' => 'Packed and handed to courier',
                'courier_name' => 'Bolt',
                'courier_type' => 'external',
                'courier_cost' => 320.5,
                'tracking_reference' => 'TRK1',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('warning', fn ($message): bool => str_contains((string) $message, 'Updated 1 of 2'));

        $a->refresh();
        $this->assertSame(Order::STATUS_DISPATCHED, $a->status);
        $this->assertSame('Bolt', $a->courier_name);
        $this->assertSame(Order::COURIER_EXTERNAL, $a->courier_type);
        $this->assertSame('320.50', $a->courier_cost);
        $this->assertSame('TRK1', $a->tracking_reference);
        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $e->fresh()->status);

        $lastAudit = AdminActivityLog::query()->where('action', 'order.bulk_updated')->orderByDesc('id')->firstOrFail();
        $this->assertSame(1, $lastAudit->properties['updated']);
        $this->assertSame(1, count($lastAudit->properties['failures']));

        $this->actingAs($this->admin)
            ->get('/admin/orders?queue=dispatch_today')
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/orders/index')
                ->where('orders.total', 2)
                ->where('orders.data', function ($rows) use ($b, $c): bool {
                    $numbers = collect($rows)->pluck('order_number')->all();

                    return in_array($b->order_number, $numbers, true)
                        && in_array($c->order_number, $numbers, true);
                }));
    }

    public function test_low_stock_alerts_bulk_variant_update_and_product_stock_filter(): void
    {
        $product = Product::factory()->withoutDefaultVariant()->create(['name' => 'Coil Pack']);

        $lowVariant = ProductVariant::factory()->create([
            'product_id' => $product->id,
            'stock' => 3,
            'price' => 2500,
            'is_active' => true,
        ]);
        ProductVariant::query()->whereKey($lowVariant->id)->update(['low_stock_threshold' => 5]);

        $outVariant = ProductVariant::factory()->create([
            'product_id' => $product->id,
            'stock' => 0,
            'price' => 1800,
            'is_active' => true,
        ]);
        ProductVariant::query()->whereKey($outVariant->id)->update(['low_stock_threshold' => 5]);

        $this->actingAs($this->admin)
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/index')
                ->where('inventory.low_count', 1)
                ->where('inventory.out_count', 1)
                ->has('inventory.variants', 2));

        $this->actingAs($this->admin)
            ->get('/admin/products?stock=low')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/products/index')
                ->where('filters.stock', 'low')
                ->where('products.total', 1)
                ->where('products.data.0.has_low_stock', true)
                ->where('products.data.0.has_out_of_stock', true));

        $this->actingAs($this->admin)
            ->get('/admin/products?stock=out')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/products/index')
                ->where('filters.stock', 'out')
                ->where('products.total', 1)
                ->where('products.data.0.has_out_of_stock', true));

        $this->actingAs($this->admin)
            ->get('/admin/products/bulk?stock=low')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/products/bulk')
                ->where('filters.stock', 'low')
                ->where('counts.low', 1)
                ->where('counts.out', 1)
                ->where('variants.total', 1)
                ->where('variants.data.0.id', $lowVariant->id)
                ->where('variants.data.0.low_stock_threshold', 5));

        $payload = [
            'variants' => [[
                'id' => $lowVariant->id,
                'price' => 3200,
                'stock' => 20,
                'low_stock_threshold' => 4,
            ]],
        ];

        $this->actingAs($this->admin)
            ->from('/admin/products/bulk?stock=low')
            ->put(route('admin.products.bulk.update'), $payload)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $lowVariant->refresh();
        $this->assertEquals(3200.0, (float) $lowVariant->price);
        $this->assertSame(20, (int) $lowVariant->stock);
        $this->assertSame(4, (int) $lowVariant->low_stock_threshold);
        $this->assertDatabaseHas('stock_movements', [
            'product_variant_id' => $lowVariant->id,
            'reason' => 'bulk_update',
            'quantity' => 17,
            'stock_after' => 20,
        ]);

        $audit = AdminActivityLog::query()->where('action', 'products.bulk_updated')->latest('id')->firstOrFail();
        $this->assertEquals(2500.0, (float) $audit->properties['variants'][0]['price']['from']);
        $this->assertEquals(3200.0, (float) $audit->properties['variants'][0]['price']['to']);
        $this->assertSame(3, $audit->properties['variants'][0]['stock']['from']);
        $this->assertSame(20, $audit->properties['variants'][0]['stock']['to']);
        $this->assertSame(5, $audit->properties['variants'][0]['low_stock_threshold']['from']);
        $this->assertSame(4, $audit->properties['variants'][0]['low_stock_threshold']['to']);

        $this->actingAs($this->admin)
            ->from('/admin/products/bulk?stock=low')
            ->put(route('admin.products.bulk.update'), $payload)
            ->assertSessionHas('info', 'No variant changes to save.');
    }

    public function test_sms_segments_templates_opt_outs_and_scheduling(): void
    {
        Queue::fake();
        app(StoreSettings::class)->set('sms.provider', 'log');

        Order::factory()->paid()->create([
            'customer_phone' => '0712345678',
            'placed_at' => now(),
        ]);
        Order::factory()->paid()->create([
            'customer_phone' => '0722000111',
            'placed_at' => now(),
        ]);
        Order::factory()->paid()->create([
            'customer_phone' => '0733000222',
            'placed_at' => now()->subDays(120),
        ]);

        $this->actingAs($this->admin)
            ->from('/admin/sms')
            ->post(route('admin.sms.opt-outs.store'), [
                'phone' => '0722 000 111',
                'reason' => 'Replied STOP',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('sms_opt_outs', [
            'phone' => '+254722000111',
            'reason' => 'Replied STOP',
        ]);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'sms.opt_out_added']);

        $this->actingAs($this->admin)
            ->get(route('admin.sms.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/sms/index')
                ->where('audience.segments', function ($segments): bool {
                    $all = collect($segments)->firstWhere('value', 'all');
                    $inactive = collect($segments)->firstWhere('value', 'inactive_90');

                    return $all !== null && $all['recipients_count'] === 2
                        && $inactive !== null && $inactive['recipients_count'] === 1;
                })
                ->where('optOuts.0.phone', '+254722000111')
                ->where('limits.unit_cost_kes', fn ($value): bool => (float) $value > 0));

        $this->actingAs($this->admin)
            ->from('/admin/sms')
            ->post(route('admin.sms.templates.store'), [
                'name' => 'Weekend offer',
                'body' => 'Weekend deal: 15% off all e-liquids today only.',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $template = SmsTemplate::query()->where('name', 'Weekend offer')->firstOrFail();

        $this->actingAs($this->admin)
            ->from('/admin/sms')
            ->post(route('admin.sms.store'), [
                'title' => 'Win back inactive buyers',
                'message' => 'We miss you! Use code COMEBACK for 10% off.',
                'audience' => SmsCampaign::AUDIENCE_CUSTOMERS,
                'segment' => 'inactive_90',
                'scheduled_at' => now()->addHour()->toDateTimeString(),
                'template_id' => $template->id,
            ])
            ->assertSessionHasNoErrors();

        $campaign = SmsCampaign::query()->where('title', 'Win back inactive buyers')->firstOrFail();

        $this->assertSame(SmsCampaign::STATUS_SCHEDULED, $campaign->status);
        $this->assertSame('inactive_90', $campaign->segment);
        $this->assertSame(1, (int) $campaign->total_recipients);
        $this->assertSame($template->id, $campaign->template_id);
        $this->assertNotNull($campaign->scheduled_at);
        Queue::assertNotPushed(SendSmsCampaignBatch::class);

        $this->artisan('sms:dispatch-scheduled')->assertSuccessful();
        $this->assertSame(SmsCampaign::STATUS_SCHEDULED, $campaign->fresh()->status);
        Queue::assertNotPushed(SendSmsCampaignBatch::class);

        $campaign->update(['scheduled_at' => now()->subMinute()]);

        $this->artisan('sms:dispatch-scheduled')->assertSuccessful();

        $campaign->refresh();
        $this->assertSame(SmsCampaign::STATUS_QUEUED, $campaign->status);
        $this->assertNotNull($campaign->queued_at);
        Queue::assertPushed(SendSmsCampaignBatch::class, fn (SendSmsCampaignBatch $job): bool => $job->campaignId === $campaign->id);

        $this->actingAs($this->admin)
            ->from('/admin/sms')
            ->post(route('admin.sms.store'), [
                'title' => 'Opted out only',
                'message' => 'This should not send to opted-out numbers.',
                'audience' => SmsCampaign::AUDIENCE_MANUAL,
                'manual_recipients' => '0722000111',
            ])
            ->assertSessionHasErrors('manual_recipients');

        $this->assertDatabaseCount('sms_campaigns', 1);

        $optOut = SmsOptOut::query()->where('phone', '+254722000111')->firstOrFail();

        $this->actingAs($this->admin)
            ->from('/admin/sms')
            ->delete(route('admin.sms.opt-outs.destroy', ['optOut' => $optOut]))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('sms_opt_outs', ['id' => $optOut->id]);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'sms.opt_out_removed']);

        $this->actingAs($this->admin)
            ->from('/admin/sms')
            ->delete(route('admin.sms.templates.destroy', ['template' => $template]))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('sms_templates', ['id' => $template->id]);
    }

    public function test_order_communication_log_and_resend_actions(): void
    {
        Mail::fake();
        Queue::fake();

        $order = Order::factory()->paid()->create([
            'customer_email' => 'comms@example.com',
            'customer_phone' => '+254712345678',
        ]);

        app(OrderCommunicationService::class)->statusUpdate($order, 'paid', 'Packed');

        OrderCommunication::query()->create([
            'order_id' => $order->id,
            'channel' => OrderCommunication::CHANNEL_EMAIL,
            'kind' => 'payment_confirmed',
            'recipient' => 'comms@example.com',
            'subject' => 'Payment received',
            'body' => 'Payment confirmed.',
            'status' => OrderCommunication::STATUS_FAILED,
            'error' => 'SMTP down',
            'sent_at' => null,
        ]);

        SmsMessage::query()->create([
            'order_id' => $order->id,
            'phone' => '+254712345678',
            'message' => 'Your order is packed.',
            'kind' => SmsMessage::KIND_TRANSACTIONAL,
            'provider' => 'log',
            'status' => SmsMessage::STATUS_SENT,
            'segments' => 1,
            'sent_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.orders.show', ['order' => $order->order_number]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/orders/show')
                ->where('order.communications', function ($communications): bool {
                    $rows = collect($communications);

                    return $rows->count() === 3
                        && $rows->contains(fn ($row): bool => $row['channel'] === 'email'
                            && $row['status'] === 'failed'
                            && $row['error'] === 'SMTP down'
                            && $row['status_label'] === 'Failed')
                        && $rows->contains(fn ($row): bool => $row['channel'] === 'sms'
                            && $row['status'] === 'sent'
                            && $row['kind_label'] === 'Order notification')
                        && $rows->contains(fn ($row): bool => $row['channel'] === 'email'
                            && $row['kind_label'] === 'Status update'
                            && $row['status'] === 'queued');
                }));

        $this->actingAs($this->admin)
            ->from(route('admin.orders.show', ['order' => $order->order_number]))
            ->post(route('admin.orders.resend-receipt', ['order' => $order->order_number]))
            ->assertSessionHas('success');

        $this->assertSame(3, OrderCommunication::query()->where('order_id', $order->id)->count());
        Mail::assertQueued(OrderReceivedMail::class, fn (OrderReceivedMail $mail): bool => $mail->hasTo('comms@example.com'));
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'order.receipt_resent']);

        $this->actingAs($this->admin)
            ->from(route('admin.orders.show', ['order' => $order->order_number]))
            ->post(route('admin.orders.resend-status', ['order' => $order->order_number]))
            ->assertSessionHas('success');

        $this->assertSame(4, OrderCommunication::query()->where('order_id', $order->id)->count());
        Mail::assertQueued(OrderStatusUpdateMail::class, fn (OrderStatusUpdateMail $mail): bool => $mail->hasTo('comms@example.com'));
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'order.status_resent']);
    }

    public function test_content_previews_and_link_checker(): void
    {
        $page = Page::query()->create([
            'title' => 'Draft Preview',
            'slug' => 'draft-preview',
            'summary' => 'A page that is not live yet.',
            'body' => 'Read our [shop](/shop) and [missing](/pages/does-not-exist) and [external](https://example.com) and [product](/products/no-such-product).',
            'is_published' => false,
            'published_at' => null,
            'show_in_header' => false,
            'show_in_footer' => false,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.content.pages.preview', ['page' => $page]))
            ->assertOk()
            ->assertInertia(fn (Assert $assert) => $assert
                ->component('PageShow')
                ->where('preview.title', 'Page preview')
                ->where('preview.live_url', null)
                ->where('page.title', 'Draft Preview')
                ->where('seo.noindex', true));

        HomepageSection::query()->create([
            'type' => 'rich_text',
            'title' => 'Draft hero',
            'body' => 'See [broken](/pages/missing-home).',
            'cta_label' => 'Shop',
            'cta_href' => '/shop',
            'is_active' => false,
            'sort_order' => 1,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.content.homepage.preview'))
            ->assertOk()
            ->assertInertia(fn (Assert $assert) => $assert
                ->component('Home')
                ->where('preview.title', 'Homepage preview')
                ->where('seo.noindex', true)
                ->where('sections', function ($sections): bool {
                    $match = collect($sections)->firstWhere('title', 'Draft hero');

                    return $match !== null
                        && $match['is_active'] === false
                        && $match['is_live'] === false;
                }));

        $this->actingAs($this->admin)
            ->get(route('admin.content.links.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $assert) => $assert
                ->component('admin/content/links')
                ->where('report.counts', function ($counts): bool {
                    return $counts['total'] === $counts['ok'] + $counts['broken'] + $counts['external']
                        && $counts['broken'] >= 3
                        && $counts['external'] >= 1
                        && $counts['ok'] >= 2;
                })
                ->where('report.items', function ($items): bool {
                    $rows = collect($items);

                    return $rows->contains(fn ($item): bool => $item['href'] === '/pages/does-not-exist' && $item['status'] === 'broken')
                        && $rows->contains(fn ($item): bool => $item['href'] === '/products/no-such-product' && $item['status'] === 'broken')
                        && $rows->contains(fn ($item): bool => $item['href'] === '/pages/missing-home' && $item['status'] === 'broken')
                        && $rows->contains(fn ($item): bool => $item['href'] === 'https://example.com' && $item['status'] === 'external');
                }));
    }

    public function test_activity_log_records_changes_and_filters(): void
    {
        $this->actingAs($this->admin)
            ->from('/admin/customers/jane@example.com')
            ->post(route('admin.customers.notes.store', ['customer' => 'jane@example.com']), [
                'body' => 'Call before delivery.',
            ])
            ->assertSessionHas('success');

        $this->actingAs($this->admin)
            ->from('/admin/sms')
            ->post(route('admin.sms.opt-outs.store'), [
                'phone' => '0722111222',
                'reason' => 'Customer asked',
            ])
            ->assertSessionHas('success');

        $this->actingAs($this->admin)
            ->get(route('admin.activity.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/activity/index')
                ->where('logs.total', 2)
                ->where('actions', function ($actions): bool {
                    $rows = collect($actions);

                    return $rows->contains('customer.note_added')
                        && $rows->contains('sms.opt_out_added');
                })
                ->where('logs.data', function ($rows): bool {
                    $row = collect($rows)->firstWhere('action', 'customer.note_added');

                    return $row !== null
                        && $row['user_name'] === 'Admin Owner'
                        && $row['user_email'] === 'admin@vape.test'
                        && is_string($row['created_at_label'])
                        && $row['created_at_label'] !== '';
                }));

        $noteRow = AdminActivityLog::query()->where('action', 'customer.note_added')->firstOrFail();
        $this->assertNotNull($noteRow->created_at);
        $this->assertNotNull($noteRow->ip_address);

        $this->actingAs($this->admin)
            ->get(route('admin.activity.index', ['action' => 'customer.note_added']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.action', 'customer.note_added')
                ->where('logs.total', 1)
                ->where('logs.data.0.action', 'customer.note_added'));

        $this->actingAs($this->admin)
            ->get(route('admin.activity.index', ['q' => 'opt-out']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('logs.total', 1)
                ->where('logs.data.0.action', 'sms.opt_out_added')
                ->where('logs.data.0.properties.phone', '+254722111222'));

        $staff = User::factory()->create(['email' => 'staff@vape.test']);
        $staff->assignRole('staff');

        $this->actingAs($staff)
            ->get(route('admin.activity.index'))
            ->assertForbidden();
    }

    public function test_operations_failed_jobs_retry_delete_and_backup_status(): void
    {
        $temp = sys_get_temp_dir().'/vape-backup-test-'.Str::random(10);

        try {
            $backupDir = $temp.'/backup-20261222-100000';
            mkdir($backupDir, 0777, true);
            file_put_contents($backupDir.'/database.sql', '-- dump');
            file_put_contents($backupDir.'/uploads.tar.gz', 'archive');
            file_put_contents($backupDir.'/manifest.txt', 'test manifest');
            touch($backupDir, time());

            config([
                'operations.backup_dir' => $temp,
                'queue.default' => 'database',
            ]);

            $payload = json_encode([
                'uuid' => (string) Str::uuid(),
                'displayName' => 'App\\Jobs\\SendSmsCampaignBatch',
                'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
                'maxTries' => 1,
                'maxExceptions' => null,
                'failOnTimeout' => false,
                'backoff' => null,
                'timeout' => 60,
                'retryUntil' => null,
                'data' => [
                    'commandName' => 'App\\Jobs\\SendSmsCampaignBatch',
                    'command' => 'O:29:"App\\Jobs\\SendSmsCampaignBatch":1:{s:10:"campaignId";i:1;}',
                ],
            ]);

            $retryUuid = (string) Str::uuid();
            $deleteUuid = (string) Str::uuid();

            DB::table('failed_jobs')->insert([
                [
                    'uuid' => $retryUuid,
                    'connection' => 'database',
                    'queue' => 'default',
                    'payload' => $payload,
                    'exception' => "RuntimeException: Something broke\n#0 trace",
                    'failed_at' => now(),
                ],
                [
                    'uuid' => $deleteUuid,
                    'connection' => 'database',
                    'queue' => 'default',
                    'payload' => $payload,
                    'exception' => "LogicException: Another failure\n#0 trace",
                    'failed_at' => now(),
                ],
            ]);

            $this->actingAs($this->admin)
                ->get(route('admin.operations.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('admin/operations/index')
                    ->where('failedJobs.total', 2)
                    ->where('queue.connection', 'database')
                    ->where('queue.pending', 0)
                    ->where('backups.status', 'ok')
                    ->where('backups.latest.name', 'backup-20261222-100000')
                    ->where('backups.latest.has_database', true)
                    ->where('backups.latest.has_uploads', true)
                    ->where('backups.latest.manifest', 'test manifest')
                    ->has('restore.steps', 6));

            $this->actingAs($this->admin)
                ->from(route('admin.operations.index'))
                ->post(route('admin.operations.failed-jobs.retry', ['uuid' => $retryUuid]))
                ->assertSessionHas('success');

            $this->assertDatabaseMissing('failed_jobs', ['uuid' => $retryUuid]);
            $this->assertSame(1, DB::table('jobs')->count());
            $this->assertDatabaseHas('admin_activity_logs', ['action' => 'operations.failed_job_retried']);

            $this->actingAs($this->admin)
                ->from(route('admin.operations.index'))
                ->delete(route('admin.operations.failed-jobs.destroy', ['uuid' => $deleteUuid]))
                ->assertSessionHas('success');

            $this->assertDatabaseMissing('failed_jobs', ['uuid' => $deleteUuid]);
            $this->assertDatabaseHas('admin_activity_logs', ['action' => 'operations.failed_job_deleted']);
        } finally {
            if (is_dir($temp)) {
                File::deleteDirectory($temp);
            }
        }
    }

    public function test_setup_health_report_and_test_email(): void
    {
        Mail::fake();

        $this->actingAs($this->admin)
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/index')
                ->where('test_email_url', route('admin.setup.test-email'))
                ->has('health.items', 6)
                ->where('health.items.0.key', 'mail')
                ->where('health.items.0.test', 'mail')
                ->where('health.items.1.key', 'payments')
                ->where('health.items.2.key', 'delivery')
                ->where('health.items.3.key', 'sms')
                ->where('health.items.3.test', 'sms')
                ->where('health.items.4.key', 'storage')
                ->where('health.items.5.key', 'queue')
                ->has('health.summary')
                ->where('health.summary.ready', fn ($value): bool => is_bool($value))
                ->has('inventory.variants')
                ->where('inventory.bulk_url', route('admin.products.bulk.edit'))
                ->where('links.customers', route('admin.customers.index'))
                ->where('links.orders_queue', route('admin.orders.index', ['queue' => 'to_pack']))
                ->where('links.manual_order', route('admin.orders.create'))
                ->where('links.operations', route('admin.operations.index'))
                ->where('links.activity', route('admin.activity.index'))
                ->where('links.link_checker', route('admin.content.links.index')));

        $this->actingAs($this->admin)
            ->from('/admin')
            ->post(route('admin.setup.test-email'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($message): bool => str_contains((string) $message, 'Test email queued to '.$this->admin->email));

        Mail::assertQueued(SmokeTestMail::class, fn (SmokeTestMail $mail): bool => $mail->hasTo($this->admin->email));
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'setup.test_email_queued']);
    }
}
