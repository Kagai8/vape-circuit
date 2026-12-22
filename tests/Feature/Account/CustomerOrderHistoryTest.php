<?php

namespace Tests\Feature\Account;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\PaymentResult;
use App\Services\Payments\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\InteractsWithPayments;
use Tests\TestCase;

class CustomerOrderHistoryTest extends TestCase
{
    use InteractsWithPayments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    private function settle(Order $order): Payment
    {
        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'fake',
            'reference' => 'PAY-'.$order->order_number.'-CUST01',
            'amount' => $order->total,
            'currency' => 'KES',
            'status' => Payment::STATUS_PENDING,
        ]);

        app(PaymentService::class)->handleResult($payment, new PaymentResult(
            status: PaymentResult::STATUS_SUCCESSFUL,
            reference: $payment->reference,
            amountMinor: Payment::toMinorUnits($payment->amount),
            currency: 'KES',
            gatewayReference: 'FAKE-7001',
            channel: 'card',
            paidAt: now(),
            gatewayResponse: 'Successful',
            metadata: ['order_number' => $order->order_number],
            raw: ['status' => 'success'],
        ));

        return $payment->fresh();
    }

    public function test_guests_are_redirected_from_account_orders(): void
    {
        $order = Order::factory()->create();

        $this->get('/account/orders')->assertRedirect('/login');
        $this->get("/account/orders/{$order->order_number}")->assertRedirect('/login');
        $this->get("/account/orders/{$order->order_number}/invoice")->assertRedirect('/login');
    }

    public function test_customer_sees_only_their_own_orders_in_the_history_list(): void
    {
        $customer = User::factory()->create();
        $other = User::factory()->create();

        $mine = Order::factory()->paid()->create([
            'user_id' => $customer->id,
            'order_number' => 'VC-261222-MINE01',
            'customer_name' => 'Wanjiku Njoroge',
            'customer_email' => $customer->email,
            'total' => 5300,
        ]);
        $mine->items()->create([
            'product_name' => 'Nebula Core Pod Kit',
            'variant_name' => 'Menthol 20mg',
            'sku' => 'VC-NEB-001',
            'unit_price' => 2500,
            'quantity' => 2,
            'line_total' => 5000,
            'snapshot' => [],
        ]);

        Order::factory()->create([
            'user_id' => $other->id,
            'order_number' => 'VC-261222-OTHER1',
            'customer_email' => $other->email,
        ]);
        Order::factory()->create([
            'user_id' => null,
            'order_number' => 'VC-261222-GUEST1',
            'customer_email' => 'guest@example.com',
        ]);

        $this->actingAs($customer)
            ->get('/account/orders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('account/orders/index')
                ->has('orders.data', 1)
                ->where('orders.data.0.order_number', 'VC-261222-MINE01')
                ->where('orders.data.0.status', 'paid')
                ->where('orders.data.0.status_label', 'Paid')
                ->where('orders.data.0.items_count', 1)
                ->where('orders.data.0.total_label', 'KES 5,300')
                ->where('orders.data.0.url', route('account.orders.show', ['order' => 'VC-261222-MINE01']))
                ->where('orders.data.0.invoice_url', route('account.orders.invoice', ['order' => 'VC-261222-MINE01'])));
    }

    public function test_customer_sees_order_detail_with_status_timeline_and_invoice(): void
    {
        $customer = User::factory()->create([
            'name' => 'Wanjiku Njoroge',
            'email' => 'wanjiku@example.com',
        ]);

        $variant = $this->makeVariant(['stock' => 10]);
        $this->actingAs($customer);
        $order = $this->placeOrder($variant, 2);
        $this->assertSame($customer->id, $order->user_id);

        $payment = $this->settle($order);

        $order->refresh();
        $item = $order->items()->firstOrFail();
        $item->forceFill([
            'snapshot' => [
                'product_url' => '/products/nebula-core-pod-kit',
                'image' => '/storage/products/nebula.png',
            ],
        ])->save();

        $this->actingAs($customer)
            ->get("/account/orders/{$order->order_number}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('account/orders/show')
                ->where('order.order_number', $order->order_number)
                ->where('order.status', 'paid')
                ->where('order.status_label', 'Paid')
                ->where('order.customer.name', 'Wanjiku Njoroge')
                ->where('order.customer.email', 'wanjiku@example.com')
                ->where('order.customer.phone', '+254712345678')
                ->where('order.address.formatted', '12 Waiyaki Way, Apt 4B, Westlands, Nairobi, Kenya')
                ->where('order.notes', 'Call on arrival')
                ->where('order.fulfilment.courier_name', null)
                ->has('order.items', 1)
                ->where('order.items.0.variant_name', 'Menthol 20mg')
                ->where('order.items.0.quantity', 2)
                ->where('order.items.0.unit_price_label', 'KES 2,500')
                ->where('order.items.0.line_total_label', 'KES 5,000')
                ->where('order.items.0.product_url', '/products/nebula-core-pod-kit')
                ->where('order.items.0.image', '/storage/products/nebula.png')
                ->where('order.subtotal_label', 'KES 5,000')
                ->where('order.delivery_fee_label', 'KES 300')
                ->where('order.total_label', 'KES 5,300')
                ->whereType('order.delivery.provider_label', 'string')
                ->whereType('order.delivery.eta_label', 'string')
                ->whereType('order.delivery.quote_id', 'string')
                ->where('order.delivery.fee_label', 'KES 300')
                ->where('order.payment.status', 'successful')
                ->where('order.payment.status_label', 'Successful')
                ->where('order.payment.reference', $payment->reference)
                ->where('order.payment.method', 'Card')
                ->where('order.payment.amount_label', 'KES 5,300')
                ->where('order.payment.payable', false)
                ->where('order.payment.pay_url', null)
                ->whereType('order.payment.message', 'string')
                ->has('order.history', 2)
                ->where('order.history.0.from_label', null)
                ->where('order.history.0.to_label', 'Awaiting payment')
                ->where('order.history.0.reason_label', 'Order placed')
                ->where('order.history.1.from_label', 'Awaiting payment')
                ->where('order.history.1.to_label', 'Paid')
                ->where('order.history.1.reason_label', 'Payment confirmed')
                ->where('order.invoice_url', route('account.orders.invoice', ['order' => $order->order_number])));

        $invoice = $this->actingAs($customer)
            ->get("/account/orders/{$order->order_number}/invoice")
            ->assertOk()
            ->assertSee('Invoice '.$order->order_number)
            ->assertSee('Wanjiku Njoroge')
            ->assertSee('wanjiku@example.com')
            ->assertSee('12 Waiyaki Way, Apt 4B, Westlands, Nairobi, Kenya')
            ->assertSee('KES 5,000')
            ->assertSee('KES 300')
            ->assertSee('KES 5,300')
            ->assertSee($payment->reference)
            ->assertSee($item->product_name)
            ->assertSee('window.print()');

        $this->assertStringContainsString('@media print', $invoice->getContent());
    }

    public function test_customers_cannot_view_or_download_another_customers_order_or_a_guest_order(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $ownersOrder = Order::factory()->paid()->create([
            'user_id' => $owner->id,
            'order_number' => 'VC-261222-OWNER1',
        ]);
        $ownersOrder->items()->create([
            'product_name' => 'Nebula Core Pod Kit',
            'variant_name' => 'Menthol 20mg',
            'sku' => 'VC-NEB-001',
            'unit_price' => 2500,
            'quantity' => 1,
            'line_total' => 2500,
            'snapshot' => [],
        ]);

        $guestOrder = Order::factory()->paid()->create([
            'user_id' => null,
            'order_number' => 'VC-261222-GUEST2',
            'customer_email' => $intruder->email,
        ]);

        $this->actingAs($intruder)->get('/account/orders/VC-261222-OWNER1')->assertForbidden();
        $this->actingAs($intruder)->get('/account/orders/VC-261222-OWNER1/invoice')->assertForbidden();
        $this->actingAs($intruder)->get('/account/orders/VC-261222-GUEST2')->assertForbidden();
        $this->actingAs($intruder)->get('/account/orders/VC-261222-GUEST2/invoice')->assertForbidden();

        $this->actingAs($owner)->get('/account/orders/VC-261222-OWNER1')->assertOk();
        $this->actingAs($owner)->get('/account/orders/VC-261222-NOPE00')->assertNotFound();
    }

    public function test_account_overview_shows_order_and_address_counts(): void
    {
        $customer = User::factory()->create();

        Order::factory()->paid()->create([
            'user_id' => $customer->id,
            'order_number' => 'VC-261222-OVER01',
            'total' => 2800,
        ]);
        $customer->addresses()->create([
            'label' => 'Home',
            'name' => 'Wanjiku Njoroge',
            'phone' => '+254712345678',
            'address_line1' => '12 Waiyaki Way',
            'city' => 'Nairobi',
            'is_default' => true,
        ]);

        $this->actingAs($customer)
            ->get('/account')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('account/index')
                ->where('ordersCount', 1)
                ->where('addressesCount', 1)
                ->where('defaultAddress.label', 'Home')
                ->has('recentOrders', 1)
                ->where('recentOrders.0.order_number', 'VC-261222-OVER01'));
    }
}
