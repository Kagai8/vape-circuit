<?php

namespace Tests\Feature\Payments;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\PaymentResult;
use App\Services\Payments\PaymentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\InteractsWithPayments;
use Tests\TestCase;

class AdminOrderTest extends TestCase
{
    use InteractsWithPayments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['name' => 'Amina Otieno']);
        $admin->assignRole('admin');

        return $admin;
    }

    private function settleOrder(Order $order, string $channel = 'card'): Payment
    {
        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'fake',
            'reference' => 'PAY-'.$order->order_number.'-TEST01',
            'amount' => $order->total,
            'currency' => 'KES',
            'status' => Payment::STATUS_PENDING,
        ]);

        app(PaymentService::class)->handleResult($payment, new PaymentResult(
            status: PaymentResult::STATUS_SUCCESSFUL,
            reference: $payment->reference,
            amountMinor: Payment::toMinorUnits($payment->amount),
            currency: 'KES',
            gatewayReference: 'FAKE-9001',
            channel: $channel,
            paidAt: now(),
            gatewayResponse: 'Successful',
            metadata: ['order_number' => $order->order_number],
            raw: ['status' => 'success'],
        ));

        return $payment->fresh();
    }

    public function test_guests_and_customers_without_admin_access_are_refused(): void
    {
        $variant = $this->makeVariant(['stock' => 10]);
        $order = $this->placeOrder($variant, 1);

        $this->get('/admin/orders')->assertRedirect('/login');
        $this->post(route('admin.orders.cancel', ['order' => $order->order_number]))->assertRedirect('/login');
        $this->post(route('admin.orders.refund', ['order' => $order->order_number]))->assertRedirect('/login');
        $this->patch(route('admin.orders.status', ['order' => $order->order_number]), ['status' => 'paid'])
            ->assertRedirect('/login');

        $customer = User::factory()->create();

        $this->actingAs($customer)->get('/admin/orders')->assertForbidden();
        $this->actingAs($customer)->get(route('admin.orders.show', ['order' => $order->order_number]))->assertForbidden();
        $this->actingAs($customer)->post(route('admin.orders.cancel', ['order' => $order->order_number]))->assertForbidden();
        $this->actingAs($customer)->post(route('admin.orders.refund', ['order' => $order->order_number]), [
            'amount' => 100,
            'reference' => 'RF-X',
        ])->assertForbidden();
        $this->actingAs($customer)->patch(route('admin.orders.status', ['order' => $order->order_number]), [
            'status' => 'cancelled',
        ])->assertForbidden();

        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
        $this->assertSame(9, $variant->fresh()->stock);

        $this->actingAs($this->admin())
            ->get('/admin/orders/VC-DOES-NOT-EXIST')
            ->assertNotFound();
    }

    public function test_staff_with_order_permissions_can_view_and_cancel_orders(): void
    {
        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);

        $this->actingAs($staff)
            ->get('/admin/orders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/orders/index')
                ->has('orders.data', 1));

        $this->actingAs($staff)
            ->get(route('admin.orders.show', ['order' => $order->order_number]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/orders/show')
                ->where('order.order_number', $order->order_number)
                ->where('actions.can_cancel', true));

        $this->actingAs($staff)
            ->post(route('admin.orders.cancel', ['order' => $order->order_number]), ['note' => 'Staff cancel'])
            ->assertRedirect(route('admin.orders.show', ['order' => $order->order_number]))
            ->assertSessionHas('success');

        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertSame(5, $variant->fresh()->stock);
    }

    public function test_orders_index_lists_orders_and_filters_by_search_and_status(): void
    {
        $admin = $this->admin();
        $variant = $this->makeVariant(['stock' => 10]);

        $pending = $this->placeOrder($variant, 1);
        $paid = $this->placeOrder($variant, 1, [
            'customer_name' => 'Brian Otieno',
            'customer_email' => 'brian@example.com',
            'customer_phone' => '0799 111 222',
        ]);
        $payment = $this->settleOrder($paid);

        $this->actingAs($admin)
            ->get('/admin/orders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/orders/index')
                ->has('orders.data', 2)
                ->where('filters.q', '')
                ->where('filters.status', '')
                ->has('statuses', count(Order::statusOptions()))
                ->where('orders.data.0.order_number', $paid->order_number)
                ->where('orders.data.0.customer_name', 'Brian Otieno')
                ->where('orders.data.0.status', 'paid')
                ->where('orders.data.0.status_label', 'Paid')
                ->where('orders.data.0.total_label', 'KES 2,800')
                ->where('orders.data.0.items_count', 1)
                ->where('orders.data.0.payment.reference', $payment->reference)
                ->where('orders.data.0.payment.status', 'successful')
                ->where('orders.data.0.payment.status_label', 'Successful')
                ->where('orders.data.0.payment.method', 'Card')
                ->where('orders.data.0.payment.provider_label', 'Fake gateway (local & test)')
                ->where('orders.data.0.url', route('admin.orders.show', ['order' => $paid->order_number]))
                ->where('orders.data.1.order_number', $pending->order_number)
                ->where('orders.data.1.status', 'pending_payment')
                ->where('orders.data.1.status_label', 'Awaiting payment')
                ->where('orders.data.1.payment', null));

        $this->actingAs($admin)
            ->get('/admin/orders?q=Brian')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders.data', 1)
                ->where('orders.data.0.order_number', $paid->order_number));

        $this->actingAs($admin)
            ->get('/admin/orders?q='.$pending->order_number)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders.data', 1)
                ->where('orders.data.0.order_number', $pending->order_number));

        $this->actingAs($admin)
            ->get('/admin/orders?status=paid')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders.data', 1)
                ->where('orders.data.0.order_number', $paid->order_number)
                ->where('filters.status', 'paid'));

        $this->actingAs($admin)
            ->get('/admin/orders?status=cancelled')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders.data', 0)
                ->where('filters.status', 'cancelled'));

        $this->actingAs($admin)
            ->get('/admin/orders?status=not-a-status')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders.data', 2)
                ->where('filters.status', ''));
    }

    public function test_order_detail_exposes_payments_history_refund_summary_and_actions(): void
    {
        $admin = $this->admin();
        $variant = $this->makeVariant(['stock' => 10]);
        $order = $this->placeOrder($variant, 2);
        $payment = $this->settleOrder($order);

        $this->actingAs($admin)
            ->post(route('admin.orders.refund', ['order' => $order->order_number]), [
                'amount' => 2000,
                'reference' => 'RF-ADM-1',
                'note' => 'Goodwill',
            ])
            ->assertRedirect(route('admin.orders.show', ['order' => $order->order_number]))
            ->assertSessionHas('success');

        $this->actingAs($admin)
            ->get(route('admin.orders.show', ['order' => $order->order_number]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/orders/show')
                ->where('order.order_number', $order->order_number)
                ->where('order.status', 'paid')
                ->where('order.status_label', 'Paid')
                ->where('order.customer.name', 'Wanjiku Njoroge')
                ->where('order.customer.email', 'wanjiku@example.com')
                ->where('order.customer.phone', '+254712345678')
                ->where('order.notes', 'Call on arrival')
                ->whereType('order.placed_at_label', 'string')
                ->whereType('order.paid_at_label', 'string')
                ->whereType('order.stock_confirmed_label', 'string')
                ->where('order.stock_released_label', null)
                ->has('order.items', 1)
                ->where('order.items.0.product_name', $order->items->first()->product_name)
                ->where('order.items.0.variant_name', 'Menthol 20mg')
                ->where('order.items.0.sku', 'VC-PAY-1')
                ->where('order.items.0.quantity', 2)
                ->where('order.items.0.unit_price_label', 'KES 2,500')
                ->where('order.items.0.line_total_label', 'KES 5,000')
                ->where('order.subtotal_label', 'KES 5,000')
                ->where('order.delivery_fee_label', 'KES 300')
                ->where('order.total_label', 'KES 5,300')
                ->whereType('order.delivery.provider_label', 'string')
                ->whereType('order.delivery.eta_label', 'string')
                ->where('order.payment.status', 'partially_refunded')
                ->where('order.payment.status_label', 'Partially refunded')
                ->where('order.payment.reference', $payment->reference)
                ->where('order.payment.method', 'Card')
                ->where('order.payment.provider_label', 'Fake gateway (local & test)')
                ->where('order.payment.amount_label', 'KES 5,300')
                ->where('order.payment.refunded_amount_label', 'KES 2,000')
                ->where('order.payment.refundable_amount', 3300)
                ->where('order.payment.refundable_amount_label', 'KES 3,300')
                ->where('order.payment.gateway_response', 'Successful')
                ->has('order.payments', 1)
                ->where('order.payments.0.id', $payment->id)
                ->where('order.payments.0.provider_label', 'Fake gateway (local & test)')
                ->where('order.payments.0.reference', $payment->reference)
                ->where('order.payments.0.amount_label', 'KES 5,300')
                ->where('order.payments.0.refunded_amount_label', 'KES 2,000')
                ->where('order.payments.0.status', 'partially_refunded')
                ->where('order.payments.0.status_label', 'Partially refunded')
                ->where('order.payments.0.method', 'Card')
                ->where('order.payments.0.channel', 'card')
                ->where('order.payments.0.provider_transaction_id', 'FAKE-9001')
                ->where('order.payments.0.gateway_response', 'Successful')
                ->where('order.payments.0.failure_reason', null)
                ->where('order.payments.0.review_reason', null)
                ->whereType('order.payments.0.paid_at_label', 'string')
                ->whereType('order.payments.0.created_at_label', 'string')
                ->whereType('order.payments.0.refunded_at_label', 'string')
                ->where('order.payments.0.refund_reference', 'RF-ADM-1')
                ->where('order.payments.0.refund_note', 'Goodwill')
                ->where('order.payments.0.refunded_by_name', 'Amina Otieno')
                ->has('order.history', 3)
                ->where('order.history.0.from_label', null)
                ->where('order.history.0.to_label', 'Awaiting payment')
                ->where('order.history.0.reason', 'order_placed')
                ->where('order.history.1.from_label', 'Awaiting payment')
                ->where('order.history.1.to_label', 'Paid')
                ->where('order.history.1.reason', 'payment_confirmed')
                ->where('order.history.1.source', 'callback')
                ->whereType('order.history.1.reason_label', 'string')
                ->whereType('order.history.1.created_at_label', 'string')
                ->where('order.history.2.from_label', 'Paid')
                ->where('order.history.2.to_label', 'Paid')
                ->where('order.history.2.reason', 'partial_refund_recorded')
                ->where('order.history.2.source', 'admin')
                ->where('order.history.2.user_name', 'Amina Otieno')
                ->has('order.webhooks', 0)
                ->has('order.internal_notes', 0)
                ->where('order.customer.is_guest', true)
                ->where('order.fulfilment.courier_name', null)
                ->whereType('order.delivery.quote_id', 'string')
                ->has('actions.manual_targets', 3)
                ->where('actions.manual_targets.0.value', 'processing')
                ->where('actions.manual_targets.0.label', 'Processing')
                ->where('actions.manual_targets.1.value', 'dispatched')
                ->where('actions.manual_targets.1.label', 'Dispatched')
                ->where('actions.manual_targets.2.value', 'cancelled')
                ->where('actions.manual_targets.2.label', 'Cancelled')
                ->where('actions.can_cancel', true)
                ->where('actions.restock_choice_required', true)
                ->where('actions.has_captured_payment', true)
                ->where('actions.can_refund', true)
                ->where('actions.refundable_amount', 3300)
                ->where('actions.refundable_amount_label', 'KES 3,300'));
    }

    public function test_order_detail_for_a_pending_order_exposes_cancel_action_only(): void
    {
        $admin = $this->admin();
        $variant = $this->makeVariant(['stock' => 10]);
        $order = $this->placeOrder($variant, 2);

        $this->actingAs($admin)
            ->get(route('admin.orders.show', ['order' => $order->order_number]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/orders/show')
                ->where('order.status', 'pending_payment')
                ->where('order.status_label', 'Awaiting payment')
                ->where('order.payment', null)
                ->has('order.payments', 0)
                ->has('order.history', 1)
                ->where('order.history.0.reason', 'order_placed')
                ->has('actions.manual_targets', 1)
                ->where('actions.manual_targets.0.value', 'cancelled')
                ->where('actions.manual_targets.0.label', 'Cancelled')
                ->where('actions.can_cancel', true)
                ->where('actions.restock_choice_required', false)
                ->where('actions.has_captured_payment', false)
                ->where('actions.can_refund', false)
                ->where('actions.refundable_amount', 0)
                ->where('actions.refundable_amount_label', 'KES 0'));
    }
}
