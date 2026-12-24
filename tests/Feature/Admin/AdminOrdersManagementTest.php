<?php

namespace Tests\Feature\Admin;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\User;
use App\Services\Payments\PaymentResult;
use App\Services\Payments\PaymentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\InteractsWithPayments;
use Tests\TestCase;

class AdminOrdersManagementTest extends TestCase
{
    use InteractsWithPayments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function admin(string $name = 'Amina Otieno'): User
    {
        $admin = User::factory()->create(['name' => $name]);
        $admin->assignRole('admin');

        return $admin;
    }

    private function staffUser(): User
    {
        $staff = User::factory()->create();
        $staff->assignRole('staff');

        return $staff;
    }

    private function settleOrder(Order $order): Payment
    {
        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'fake',
            'reference' => 'PAY-'.$order->order_number.'-MGMT01',
            'amount' => $order->total,
            'currency' => 'KES',
            'status' => Payment::STATUS_PENDING,
        ]);

        app(PaymentService::class)->handleResult($payment, new PaymentResult(
            status: PaymentResult::STATUS_SUCCESSFUL,
            reference: $payment->reference,
            amountMinor: Payment::toMinorUnits($payment->amount),
            currency: 'KES',
            gatewayReference: 'FAKE-9101',
            channel: 'card',
            paidAt: now(),
            gatewayResponse: 'Successful',
            metadata: ['order_number' => $order->order_number],
            raw: ['status' => 'success'],
        ));

        return $payment->fresh();
    }

    public function test_order_routes_require_staff_or_admin_permissions(): void
    {
        $variant = $this->makeVariant(['stock' => 10]);
        $order = $this->placeOrder($variant, 2);
        $url = route('admin.orders.show', ['order' => $order->order_number]);

        $this->get('/admin/orders')->assertRedirect('/login');
        $this->get($url)->assertRedirect('/login');
        $this->post(route('admin.orders.notes.store', ['order' => $order->order_number]), ['body' => 'Guest note'])->assertRedirect('/login');
        $this->patch(route('admin.orders.status', ['order' => $order->order_number]), ['status' => 'cancelled'])->assertRedirect('/login');
        $this->post(route('admin.orders.cancel', ['order' => $order->order_number]))->assertRedirect('/login');

        $customer = User::factory()->create();

        $this->actingAs($customer)->get('/admin/orders')->assertForbidden();
        $this->actingAs($customer)->get($url)->assertForbidden();
        $this->actingAs($customer)->post(route('admin.orders.notes.store', ['order' => $order->order_number]), ['body' => 'Customer note'])->assertForbidden();
        $this->actingAs($customer)->patch(route('admin.orders.status', ['order' => $order->order_number]), ['status' => 'cancelled'])->assertForbidden();
        $this->actingAs($customer)->post(route('admin.orders.cancel', ['order' => $order->order_number]))->assertForbidden();
        $this->actingAs($customer)->post(route('admin.orders.refund', ['order' => $order->order_number]), ['amount' => 100, 'reference' => 'RF-X'])->assertForbidden();

        $staff = $this->staffUser();

        $this->actingAs($staff)->get('/admin/orders')->assertOk();
        $this->actingAs($staff)->get($url)->assertOk();
        $this->actingAs($staff)
            ->post(route('admin.orders.notes.store', ['order' => $order->order_number]), ['body' => 'Staff note about delivery'])
            ->assertRedirect();
        $this->assertDatabaseHas('order_notes', ['order_id' => $order->id, 'user_id' => $staff->id, 'body' => 'Staff note about delivery']);
        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
    }

    public function test_order_list_supports_payment_status_filters_and_payment_reference_search(): void
    {
        $admin = $this->admin();
        $variant = $this->makeVariant(['stock' => 10]);

        $pending = $this->placeOrder($variant, 1, ['customer_name' => 'Grace Waithera']);
        $paid = $this->placeOrder($variant, 1, ['customer_name' => 'Brian Otieno']);
        $payment = $this->settleOrder($paid);

        $this->actingAs($admin)
            ->get('/admin/orders?payment_status=successful')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/orders/index')
                ->where('filters.payment_status', 'successful')
                ->has('orders.data', 1)
                ->where('orders.data.0.order_number', $paid->order_number)
                ->where('orders.data.0.is_guest', true)
                ->has('paymentStatuses', 7));

        $this->actingAs($admin)
            ->get('/admin/orders?payment_status=none')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.payment_status', 'none')
                ->has('orders.data', 1)
                ->where('orders.data.0.order_number', $pending->order_number));

        $this->actingAs($admin)
            ->get('/admin/orders?q='.$payment->reference)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.q', $payment->reference)
                ->has('orders.data', 1)
                ->where('orders.data.0.order_number', $paid->order_number));

        $this->actingAs($admin)
            ->get('/admin/orders?q=FAKE-9101')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders.data', 1)
                ->where('orders.data.0.order_number', $paid->order_number));

        $this->actingAs($admin)
            ->get('/admin/orders?status=shipped')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.status', '')
                ->has('orders.data', 2));
    }

    public function test_order_detail_shows_guest_flag_address_quote_pickup_webhooks_and_notes(): void
    {
        $admin = $this->admin();
        $customer = User::factory()->create(['name' => 'Wanjiku Njoroge', 'email' => 'wanjiku@example.com']);

        $order = Order::factory()->paid()->create([
            'user_id' => $customer->id,
            'order_number' => 'VC-261222-DETAIL',
            'customer_name' => 'Wanjiku Njoroge',
            'customer_email' => 'wanjiku@example.com',
            'customer_phone' => '+254712345678',
            'subtotal' => 2500,
            'delivery_fee' => 300,
            'total' => 2800,
            'delivery_notes' => 'Call on arrival',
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
            'delivery_quote' => [
                'provider' => 'flat_rate',
                'provider_label' => 'Local flat-rate estimate',
                'quote_id' => 'flat_quote_12345',
                'fee' => 300.0,
                'fee_label' => 'KES 300',
                'eta_label' => '30–60 min',
                'expires_at' => now()->addMinutes(15)->toIso8601String(),
                'pickup' => [
                    'name' => 'Vape Circuit Pickup Point',
                    'phone' => '+254711000111',
                    'address' => 'Kimathi Street',
                    'city' => 'Nairobi',
                ],
            ],
            'delivery_quote_expires_at' => now()->addMinutes(15),
        ]);

        $order->items()->create([
            'product_name' => 'Nebula Core Pod Kit',
            'variant_name' => 'Menthol 20mg',
            'sku' => 'VC-NEB-001',
            'unit_price' => 2500,
            'quantity' => 1,
            'line_total' => 2500,
            'snapshot' => [],
        ]);

        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'fake',
            'reference' => 'PAY-VC-261222-DETAIL-WEB01',
            'amount' => 2800,
            'currency' => 'KES',
            'status' => Payment::STATUS_SUCCESSFUL,
            'channel' => 'mobile_money',
            'provider_transaction_id' => 'FAKE-WEBHOOK-77',
            'gateway_response' => 'Successful',
            'paid_at' => now(),
        ]);

        PaymentWebhookEvent::query()->create([
            'provider' => 'fake',
            'event_id' => 'evt_1001',
            'event_type' => 'charge.success',
            'reference' => $payment->reference,
            'payload' => ['event' => 'charge.success'],
            'status' => PaymentWebhookEvent::STATUS_PROCESSED,
            'note' => 'Processed successfully.',
            'payment_id' => $payment->id,
            'received_at' => now(),
            'processed_at' => now(),
        ]);

        // A webhook for a different order must not leak into this one.
        PaymentWebhookEvent::query()->create([
            'provider' => 'fake',
            'event_id' => 'evt_other',
            'event_type' => 'charge.success',
            'reference' => 'PAY-SOME-OTHER-ORDER',
            'payload' => [],
            'status' => PaymentWebhookEvent::STATUS_IGNORED,
            'note' => 'Unknown payment reference.',
            'received_at' => now()->subMinute(),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.orders.notes.store', ['order' => $order->order_number]), ['body' => '  Customer confirmed pickup time.  '])
            ->assertRedirect()
            ->assertSessionHas('success', 'Internal note added to order VC-261222-DETAIL.');

        $this->actingAs($admin)
            ->get(route('admin.orders.show', ['order' => $order->order_number]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/orders/show')
                ->where('order.customer.name', 'Wanjiku Njoroge')
                ->where('order.customer.email', 'wanjiku@example.com')
                ->where('order.customer.phone', '+254712345678')
                ->where('order.customer.is_guest', false)
                ->where('order.address.formatted', '12 Waiyaki Way, Apt 4B, Westlands, Nairobi, Kenya')
                ->where('order.notes', 'Call on arrival')
                ->where('order.delivery.provider_label', 'Local flat-rate estimate')
                ->where('order.delivery.eta_label', '30–60 min')
                ->where('order.delivery.quote_id', 'flat_quote_12345')
                ->where('order.delivery.fee_label', 'KES 300')
                ->whereType('order.delivery.expires_at_label', 'string')
                ->where('order.delivery.pickup.name', 'Vape Circuit Pickup Point')
                ->where('order.delivery.pickup.phone', '+254711000111')
                ->where('order.delivery.pickup.address', 'Kimathi Street')
                ->where('order.delivery.pickup.city', 'Nairobi')
                ->has('order.webhooks', 1)
                ->where('order.webhooks.0.event_id', 'evt_1001')
                ->where('order.webhooks.0.event_type', 'charge.success')
                ->where('order.webhooks.0.reference', $payment->reference)
                ->where('order.webhooks.0.status', 'processed')
                ->where('order.webhooks.0.note', 'Processed successfully.')
                ->where('order.webhooks.0.provider_label', 'Fake gateway (local & test)')
                ->whereType('order.webhooks.0.received_at_label', 'string')
                ->whereType('order.webhooks.0.processed_at_label', 'string')
                ->has('order.internal_notes', 1)
                ->where('order.internal_notes.0.body', 'Customer confirmed pickup time.')
                ->where('order.internal_notes.0.user_name', 'Amina Otieno')
                ->whereType('order.internal_notes.0.created_at_label', 'string'));
    }

    public function test_internal_note_requires_content(): void
    {
        $admin = $this->admin();
        $order = Order::factory()->create();

        $this->actingAs($admin)
            ->from(route('admin.orders.show', ['order' => $order->order_number]))
            ->post(route('admin.orders.notes.store', ['order' => $order->order_number]), ['body' => '   '])
            ->assertRedirect(route('admin.orders.show', ['order' => $order->order_number]))
            ->assertSessionHasErrors(['body' => 'Write a note before saving it.']);

        $this->actingAs($admin)
            ->from(route('admin.orders.show', ['order' => $order->order_number]))
            ->post(route('admin.orders.notes.store', ['order' => $order->order_number]), ['body' => 'x'])
            ->assertSessionHasErrors('body');

        $this->assertSame(0, $order->internalNotes()->count());
    }

    public function test_manual_status_transitions_record_fulfilment_details_and_history(): void
    {
        $admin = $this->admin();
        $variant = $this->makeVariant(['stock' => 10]);
        $order = $this->placeOrder($variant, 2);
        $this->settleOrder($order);
        $order->refresh();
        $this->assertSame(Order::STATUS_PAID, $order->status);

        $url = route('admin.orders.show', ['order' => $order->order_number]);

        $this->actingAs($admin)
            ->patch(route('admin.orders.status', ['order' => $order->order_number]), [
                'status' => 'processing',
                'note' => 'Packing now',
            ])
            ->assertRedirect($url)
            ->assertSessionHas('success', "Order {$order->order_number} moved from Paid to Processing.");

        $order->refresh();
        $this->assertSame(Order::STATUS_PROCESSING, $order->status);
        $last = $order->statusHistory()->reorder()->orderByDesc('id')->firstOrFail();
        $this->assertSame('manual_status_update', $last->reason);
        $this->assertSame('admin', $last->source);
        $this->assertSame($admin->id, $last->user_id);
        $this->assertSame('Packing now', $last->note);

        $this->actingAs($admin)
            ->patch(route('admin.orders.status', ['order' => $order->order_number]), [
                'status' => 'dispatched',
                'courier_name' => '  Glovo Couriers  ',
                'courier_type' => 'external',
                'courier_cost' => '450.50',
                'tracking_reference' => 'GLV-778899',
                'note' => 'Handed to rider',
            ])
            ->assertRedirect($url)
            ->assertSessionHas('success', "Order {$order->order_number} moved from Processing to Dispatched.");

        $order->refresh();
        $this->assertSame(Order::STATUS_DISPATCHED, $order->status);
        $this->assertSame('Glovo Couriers', $order->courier_name);
        $this->assertSame(Order::COURIER_EXTERNAL, $order->courier_type);
        $this->assertSame('450.50', $order->courier_cost);
        $this->assertSame('External courier', $order->courierTypeLabel());
        $this->assertSame('GLV-778899', $order->tracking_reference);
        $this->assertNotNull($order->dispatched_at);
        $this->assertNull($order->delivered_at);

        // Dispatched orders cannot be sent backwards or cancelled.
        $this->actingAs($admin)
            ->from($url)
            ->patch(route('admin.orders.status', ['order' => $order->order_number]), ['status' => 'processing'])
            ->assertRedirect($url)
            ->assertSessionHas('error', "Order {$order->order_number} cannot be manually moved from Dispatched to Processing.");

        $this->actingAs($admin)
            ->from($url)
            ->patch(route('admin.orders.status', ['order' => $order->order_number]), ['status' => 'cancelled'])
            ->assertRedirect($url)
            ->assertSessionHas('error', "Order {$order->order_number} cannot be manually moved from Dispatched to Cancelled.");

        $this->actingAs($admin)
            ->from($url)
            ->post(route('admin.orders.cancel', ['order' => $order->order_number]), ['note' => 'Too late'])
            ->assertRedirect($url)
            ->assertSessionHas('error', "Order {$order->order_number} cannot be cancelled while it is Dispatched.");

        $this->assertSame(Order::STATUS_DISPATCHED, $order->fresh()->status);

        $this->actingAs($admin)
            ->patch(route('admin.orders.status', ['order' => $order->order_number]), [
                'status' => 'delivered',
                'delivered_to' => '  Wanjiku N.  ',
                'note' => 'Signed at reception',
            ])
            ->assertRedirect($url)
            ->assertSessionHas('success', "Order {$order->order_number} moved from Dispatched to Delivered.");

        $order->refresh();
        $this->assertSame(Order::STATUS_DELIVERED, $order->status);
        $this->assertNotNull($order->delivered_at);
        $this->assertSame('Wanjiku N.', $order->delivered_to);

        $history = $order->statusHistory()->get();
        $this->assertSame(
            ['order_placed', 'payment_confirmed', 'manual_status_update', 'manual_status_update', 'manual_status_update'],
            $history->pluck('reason')->all(),
        );
        $this->assertSame(
            ['delivered'],
            $order->statusHistory()->where('note', 'Signed at reception')->pluck('to_status')->all(),
        );

        $this->actingAs($admin)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.fulfilment.courier_name', 'Glovo Couriers')
                ->where('order.fulfilment.courier_type', 'external')
                ->where('order.fulfilment.courier_type_label', 'External courier')
                ->where('order.fulfilment.courier_cost', 450.5)
                ->where('order.fulfilment.courier_cost_label', 'KES 450.50')
                ->where('order.fulfilment.tracking_reference', 'GLV-778899')
                ->where('order.fulfilment.delivered_to', 'Wanjiku N.')
                ->whereType('order.dispatched_at_label', 'string')
                ->whereType('order.delivered_at_label', 'string')
                ->has('actions.manual_targets', 0));

        // Delivered is terminal for manual transitions other than a refund.
        $this->actingAs($admin)
            ->from($url)
            ->patch(route('admin.orders.status', ['order' => $order->order_number]), ['status' => 'cancelled'])
            ->assertSessionHas('error', "Order {$order->order_number} cannot be manually moved from Delivered to Cancelled.");

        $this->assertSame(Order::STATUS_DELIVERED, $order->fresh()->status);
    }

    public function test_dispatch_validates_courier_type_and_cost_before_saving(): void
    {
        $admin = $this->admin();
        $variant = $this->makeVariant(['stock' => 10]);
        $order = $this->placeOrder($variant, 1);
        $this->settleOrder($order);
        $order->refresh();

        $url = route('admin.orders.show', ['order' => $order->order_number]);

        $this->actingAs($admin)
            ->patch(route('admin.orders.status', ['order' => $order->order_number]), ['status' => 'processing'])
            ->assertSessionHas('success');

        $this->actingAs($admin)
            ->from($url)
            ->patch(route('admin.orders.status', ['order' => $order->order_number]), [
                'status' => 'dispatched',
                'courier_name' => 'Fake Courier',
                'courier_type' => 'drone',
                'courier_cost' => -5,
            ])
            ->assertRedirect($url)
            ->assertSessionHasErrors(['courier_type', 'courier_cost']);

        $order->refresh();

        $this->assertSame(Order::STATUS_PROCESSING, $order->status);
        $this->assertNull($order->courier_type);
        $this->assertNull($order->courier_cost);
        $this->assertNull($order->courier_name);

        $this->actingAs($admin)
            ->patch(route('admin.orders.status', ['order' => $order->order_number]), [
                'status' => 'dispatched',
                'courier_type' => 'own_driver',
                'courier_cost' => '0',
            ])
            ->assertSessionHas('success');

        $order->refresh();

        $this->assertSame(Order::STATUS_DISPATCHED, $order->status);
        $this->assertSame(Order::COURIER_OWN_DRIVER, $order->courier_type);
        $this->assertSame('0.00', $order->courier_cost);
    }

    public function test_delivery_defaults_the_recipient_to_the_delivery_address_name(): void
    {
        $admin = $this->admin();
        $variant = $this->makeVariant(['stock' => 10]);
        $order = $this->placeOrder($variant, 1);
        $this->settleOrder($order);
        $order->refresh();

        $this->actingAs($admin)
            ->patch(route('admin.orders.status', ['order' => $order->order_number]), ['status' => 'dispatched'])
            ->assertSessionHas('success');

        $this->actingAs($admin)
            ->patch(route('admin.orders.status', ['order' => $order->order_number]), ['status' => 'delivered', 'delivered_to' => ''])
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame(Order::STATUS_DELIVERED, $order->status);
        $this->assertSame('Wanjiku Njoroge', $order->delivered_to);
    }

    public function test_cancellation_restock_policy_and_captured_payment_warning(): void
    {
        $admin = $this->admin();
        $url = fn (Order $order): string => route('admin.orders.show', ['order' => $order->order_number]);

        // Unpaid pending order: stock is always restored.
        $pendingVariant = $this->makeVariant(['stock' => 10]);
        $pending = $this->placeOrder($pendingVariant, 2);
        $this->assertSame(8, $pendingVariant->fresh()->stock);

        $this->actingAs($admin)
            ->post(route('admin.orders.cancel', ['order' => $pending->order_number]), ['note' => 'Customer asked to cancel', 'restock' => false])
            ->assertRedirect($url($pending))
            ->assertSessionHas('success', "Order {$pending->order_number} cancelled (was Awaiting payment). Any reserved stock was restored.");

        $pending->refresh();
        $this->assertSame(Order::STATUS_CANCELLED, $pending->status);
        $this->assertNotNull($pending->cancelled_at);
        $this->assertNotNull($pending->stock_released_at);
        $this->assertSame(10, $pendingVariant->fresh()->stock);
        $history = $pending->statusHistory()->reorder()->orderByDesc('id')->firstOrFail();
        $this->assertSame('manual_cancel', $history->reason);
        $this->assertSame('admin', $history->source);
        $this->assertSame($admin->id, $history->user_id);
        $this->assertSame('Customer asked to cancel Reserved stock restored (2 unit(s)).', $history->note);

        // Paid order cancelled without restocking keeps stock deducted.
        $noRestockVariant = $this->makeVariant(['stock' => 10]);
        $paidNoRestock = $this->placeOrder($noRestockVariant, 2);
        $this->settleOrder($paidNoRestock);
        $paidNoRestock->refresh();
        $this->assertSame(8, $noRestockVariant->fresh()->stock);

        $this->actingAs($admin)
            ->post(route('admin.orders.cancel', ['order' => $paidNoRestock->order_number]), ['note' => 'Damaged item', 'restock' => false])
            ->assertRedirect($url($paidNoRestock))
            ->assertSessionHas('success', "Order {$paidNoRestock->order_number} cancelled (was Paid). Stock was not restocked. Record the refund once the money has been returned.");

        $paidNoRestock->refresh();
        $this->assertSame(Order::STATUS_CANCELLED, $paidNoRestock->status);
        $this->assertNull($paidNoRestock->stock_released_at);
        $this->assertSame(8, $noRestockVariant->fresh()->stock);
        $noRestockHistory = $paidNoRestock->statusHistory()->reorder()->orderByDesc('id')->firstOrFail();
        $this->assertSame('Damaged item Stock was not restocked.', $noRestockHistory->note);

        // Paid order cancelled with restock restores stock.
        $restockVariant = $this->makeVariant(['stock' => 10]);
        $paidRestock = $this->placeOrder($restockVariant, 2);
        $this->settleOrder($paidRestock);
        $paidRestock->refresh();

        $this->actingAs($admin)
            ->post(route('admin.orders.cancel', ['order' => $paidRestock->order_number]), ['restock' => true])
            ->assertRedirect($url($paidRestock))
            ->assertSessionHas('success', "Order {$paidRestock->order_number} cancelled (was Paid). Any reserved stock was restored. Record the refund once the money has been returned.");

        $paidRestock->refresh();
        $this->assertSame(Order::STATUS_CANCELLED, $paidRestock->status);
        $this->assertNotNull($paidRestock->stock_released_at);
        $this->assertSame(10, $restockVariant->fresh()->stock);

        // Cancelling via the status endpoint also applies the restock policy.
        $viaStatusVariant = $this->makeVariant(['stock' => 10]);
        $viaStatus = $this->placeOrder($viaStatusVariant, 1);
        $this->settleOrder($viaStatus);
        $viaStatus->refresh();

        $this->actingAs($admin)
            ->patch(route('admin.orders.status', ['order' => $viaStatus->order_number]), [
                'status' => 'cancelled',
                'restock' => false,
                'note' => 'Fraud check',
            ])
            ->assertRedirect($url($viaStatus))
            ->assertSessionHas('success', "Order {$viaStatus->order_number} moved from Paid to Cancelled.");

        $viaStatus->refresh();
        $this->assertSame(Order::STATUS_CANCELLED, $viaStatus->status);
        $this->assertSame(9, $viaStatusVariant->fresh()->stock);
        $this->assertNull($viaStatus->stock_released_at);
        $this->assertSame(
            'Fraud check Stock was not restocked.',
            $viaStatus->statusHistory()->reorder()->orderByDesc('id')->firstOrFail()->note,
        );

        // Cancelling an already cancelled order is refused without a second history entry.
        $this->actingAs($admin)
            ->from($url($pending))
            ->post(route('admin.orders.cancel', ['order' => $pending->order_number]))
            ->assertRedirect($url($pending))
            ->assertSessionHas('error', "Order {$pending->order_number} cannot be cancelled while it is Cancelled.");

        $this->assertSame(2, $pending->statusHistory()->count());
    }

    public function test_transitions_accept_an_insufficient_payment_for_manual_review_orders(): void
    {
        $admin = $this->admin();
        $order = Order::factory()->paymentReview()->create([
            'order_number' => 'VC-261222-REVIEW',
            'total' => 2800,
            'subtotal' => 2500,
            'delivery_fee' => 300,
        ]);

        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'fake',
            'reference' => 'PAY-VC-261222-REVIEW-RV01',
            'amount' => 2800,
            'currency' => 'KES',
            'status' => Payment::STATUS_NEEDS_REVIEW,
            'channel' => 'card',
            'review_reason' => 'Amount mismatch: expected KES 2,800 but the gateway reported KES 2,500.',
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.orders.status', ['order' => $order->order_number]), [
                'status' => 'paid',
                'note' => 'Verified with provider',
            ])
            ->assertRedirect(route('admin.orders.show', ['order' => $order->order_number]))
            ->assertSessionHas('success', 'Order VC-261222-REVIEW moved from Payment under review to Paid.');

        $order->refresh();
        $payment->refresh();

        $this->assertSame(Order::STATUS_PAID, $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertSame(Payment::STATUS_SUCCESSFUL, $payment->status);
        $this->assertNull($payment->review_reason);
    }
}
