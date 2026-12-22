<?php

namespace Tests\Feature\Payments;

use App\Mail\Payments\AdminPaidOrderAlert;
use App\Mail\Payments\PaymentConfirmedMail;
use App\Mail\Payments\PaymentReviewAlert;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\FakePaymentGateway;
use App\Services\Settings\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\InteractsWithPayments;
use Tests\TestCase;

class PaymentFlowTest extends TestCase
{
    use InteractsWithPayments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    private function signedOrderUrl(Order $order, array $query = []): string
    {
        return URL::temporarySignedRoute(
            'orders.show',
            now()->addDays(30),
            ['order' => $order->order_number, ...$query],
        );
    }

    private function startFakePayment(Order $order): Payment
    {
        $payUrl = URL::temporarySignedRoute(
            'orders.pay',
            now()->addDays(30),
            ['order' => $order->order_number],
        );

        $response = $this->post($payUrl);
        $payment = Payment::query()->latest('id')->firstOrFail();

        $response->assertRedirect(route('payments.fake.checkout', ['reference' => $payment->reference]));

        return $payment;
    }

    public function test_customer_can_pay_with_the_fake_gateway_and_see_the_confirmed_order(): void
    {
        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);

        $this->assertSame(3, $variant->fresh()->stock);

        $this->get($this->signedOrderUrl($order))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OrderConfirmation')
                ->where('order.status', 'pending_payment')
                ->where('order.payment.payable', true)
                ->where('order.payment.status', null)
                ->where('order.payment.amount_label', 'KES 5,300')
                ->where('order.payment.return_state', null)
                ->whereType('order.payment.pay_url', 'string'));

        $payment = $this->startFakePayment($order);

        $this->assertSame('fake', $payment->provider);
        $this->assertSame(Payment::STATUS_PENDING, $payment->status);
        $this->assertNotNull($payment->authorization_url);

        $this->get(route('payments.fake.checkout', ['reference' => $payment->reference]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Payments/FakeCheckout')
                ->where('reference', $payment->reference)
                ->where('amount_label', 'KES 5,300')
                ->where('currency', 'KES')
                ->where('email', 'wanjiku@example.com')
                ->where('customer_name', 'Wanjiku Njoroge')
                ->where('order_number', $order->order_number)
                ->where('payment_status', 'pending'));

        $submit = $this->post(route('payments.fake.checkout.submit', ['reference' => $payment->reference]), [
            'outcome' => 'success',
        ]);

        $submit->assertRedirect(route('payments.callback', [
            'provider' => 'fake',
            'reference' => $payment->reference,
            'trxref' => $payment->reference,
        ]));

        $callback = $this->get(route('payments.callback', [
            'provider' => 'fake',
            'reference' => $payment->reference,
        ]));

        $callback->assertRedirect();
        $returnUrl = (string) $callback->headers->get('Location');

        $this->assertStringContainsString('/orders/'.$order->order_number, $returnUrl);
        $this->assertStringContainsString('payment=success', $returnUrl);
        $this->assertStringContainsString('signature=', $returnUrl);

        $order->refresh();
        $payment->refresh();

        $this->assertSame(Order::STATUS_PAID, $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertNotNull($order->stock_confirmed_at);
        $this->assertSame(3, $variant->fresh()->stock);

        $this->assertSame(Payment::STATUS_SUCCESSFUL, $payment->status);
        $this->assertSame('card', $payment->channel);
        $this->assertSame('Approved', $payment->gateway_response);
        $this->assertNotNull($payment->paid_at);
        $this->assertStringStartsWith('FAKE-', (string) $payment->provider_transaction_id);

        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'from_status' => Order::STATUS_PENDING_PAYMENT,
            'to_status' => Order::STATUS_PAID,
            'reason' => 'payment_confirmed',
            'source' => 'callback',
        ]);

        Mail::assertQueued(PaymentConfirmedMail::class, function (PaymentConfirmedMail $mail) use ($order, $payment): bool {
            return $mail->hasTo('wanjiku@example.com')
                && $mail->order->is($order)
                && $mail->payment->is($payment);
        });

        Mail::assertQueued(AdminPaidOrderAlert::class, function (AdminPaidOrderAlert $mail) use ($order, $payment): bool {
            return $mail->hasTo('hello@vapecircuit.co.ke')
                && $mail->order->is($order)
                && $mail->payment->is($payment);
        });

        Mail::assertNotQueued(PaymentReviewAlert::class);

        $this->get($returnUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OrderConfirmation')
                ->where('order.status', 'paid')
                ->where('order.status_label', 'Paid')
                ->where('order.payment.status', 'successful')
                ->where('order.payment.status_label', 'Successful')
                ->where('order.payment.reference', $payment->reference)
                ->where('order.payment.method', 'Card')
                ->where('order.payment.payable', false)
                ->where('order.payment.pay_url', null)
                ->where('order.payment.return_state', 'success')
                ->where('order.payment.gateway_response', 'Approved'));
    }

    public function test_failed_payment_leaves_the_order_payable_and_a_retry_can_succeed(): void
    {
        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);

        $first = $this->startFakePayment($order);

        $this->post(route('payments.fake.checkout.submit', ['reference' => $first->reference]), [
            'outcome' => 'failed',
        ]);

        $callback = $this->get(route('payments.callback', [
            'provider' => 'fake',
            'reference' => $first->reference,
        ]));

        $returnUrl = (string) $callback->headers->get('Location');
        $this->assertStringContainsString('payment=failed', $returnUrl);

        $order->refresh();
        $first->refresh();

        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->status);
        $this->assertSame(Payment::STATUS_FAILED, $first->status);
        $this->assertSame('Declined by fake gateway', $first->failure_reason);
        $this->assertSame(3, $variant->fresh()->stock);

        Mail::assertNotQueued(PaymentConfirmedMail::class);
        Mail::assertNotQueued(AdminPaidOrderAlert::class);

        $this->get($returnUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OrderConfirmation')
                ->where('order.status', 'pending_payment')
                ->where('order.payment.status', 'failed')
                ->where('order.payment.gateway_response', 'Declined by fake gateway')
                ->where('order.payment.return_state', 'failed')
                ->where('order.payment.payable', true)
                ->whereType('order.payment.pay_url', 'string'));

        $second = $this->startFakePayment($order);

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(2, $order->payments()->count());
        $this->assertSame(Payment::STATUS_PENDING, $second->status);

        $this->post(route('payments.fake.checkout.submit', ['reference' => $second->reference]), [
            'outcome' => 'success',
        ]);

        $this->get(route('payments.callback', [
            'provider' => 'fake',
            'reference' => $second->reference,
        ]))->assertRedirect();

        $order->refresh();
        $first->refresh();
        $second->refresh();

        $this->assertSame(Order::STATUS_PAID, $order->status);
        $this->assertSame(Payment::STATUS_FAILED, $first->status);
        $this->assertSame(Payment::STATUS_SUCCESSFUL, $second->status);
        $this->assertSame($second->reference, $order->latestPayment->reference);

        Mail::assertQueued(PaymentConfirmedMail::class, 1);
        Mail::assertQueued(AdminPaidOrderAlert::class, 1);
    }

    public function test_pending_callback_shows_verifying_state_and_duplicate_callbacks_are_idempotent(): void
    {
        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);

        $payment = $this->startFakePayment($order);
        $gateway = app(FakePaymentGateway::class);

        $gateway->simulate($payment->reference, 'pending');

        $callback = $this->get(route('payments.callback', [
            'provider' => 'fake',
            'reference' => $payment->reference,
        ]));
        $returnUrl = (string) $callback->headers->get('Location');

        $this->assertStringContainsString('payment=pending', $returnUrl);
        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);

        $this->get($returnUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OrderConfirmation')
                ->where('order.status', 'pending_payment')
                ->where('order.payment.return_state', 'pending')
                ->where('order.payment.status', 'pending')
                ->where('order.payment.payable', true));

        $gateway->simulate($payment->reference, 'success');

        $success = $this->get(route('payments.callback', [
            'provider' => 'fake',
            'reference' => $payment->reference,
        ]));
        $this->assertStringContainsString('payment=success', (string) $success->headers->get('Location'));

        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);
        $this->assertSame(Payment::STATUS_SUCCESSFUL, $payment->fresh()->status);
        Mail::assertQueued(PaymentConfirmedMail::class, 1);
        Mail::assertQueued(AdminPaidOrderAlert::class, 1);

        // A duplicate callback returning success must not resend mail or append history.
        $duplicate = $this->get(route('payments.callback', [
            'provider' => 'fake',
            'reference' => $payment->reference,
        ]));
        $this->assertStringContainsString('payment=success', (string) $duplicate->headers->get('Location'));

        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);
        $this->assertSame(Payment::STATUS_SUCCESSFUL, $payment->fresh()->status);
        Mail::assertQueued(PaymentConfirmedMail::class, 1);
        Mail::assertQueued(AdminPaidOrderAlert::class, 1);
        $this->assertSame(
            1,
            $order->statusHistory()->where('reason', 'payment_confirmed')->count(),
        );
    }

    public function test_pay_requires_owner_or_signed_url_and_expired_orders_cannot_be_paid(): void
    {
        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);

        $this->post('/orders/'.$order->order_number.'/pay')->assertForbidden();

        $signedPayUrl = URL::temporarySignedRoute(
            'orders.pay',
            now()->addDays(30),
            ['order' => $order->order_number],
        );

        $tampered = preg_replace('/(signature=)[^&]+/', '$1'.str_repeat('b', 64), $signedPayUrl);
        $this->post($tampered)->assertForbidden();

        $this->assertDatabaseCount('payments', 0);

        $order->update(['stock_reserved_until' => now()->subMinute()]);

        $response = $this->post($signedPayUrl);
        $response->assertRedirect();
        $response->assertSessionHas('error');

        $order->refresh();
        $this->assertSame(Order::STATUS_EXPIRED, $order->status);
        $this->assertSame(5, $variant->fresh()->stock);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_signed_in_owner_can_pay_without_a_signed_url_and_other_users_are_blocked(): void
    {
        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);

        $owner = User::factory()->create();
        $other = User::factory()->create();
        $order->update(['user_id' => $owner->id]);

        $this->actingAs($other)
            ->post('/orders/'.$order->order_number.'/pay')
            ->assertForbidden();

        $this->actingAs($owner)
            ->post('/orders/'.$order->order_number.'/pay')
            ->assertRedirect();

        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
    }

    public function test_paystack_verification_failures_land_on_the_verifying_state(): void
    {
        $this->configurePaystack();

        Http::fake([
            'https://api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => [
                    'authorization_url' => 'https://checkout.paystack.com/verify-fail',
                    'access_code' => 'verify-fail',
                    'reference' => 'placeholder',
                ],
            ]),
            'https://api.paystack.co/transaction/verify/*' => Http::response(['status' => false], 500),
        ]);

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);

        $payUrl = URL::temporarySignedRoute('orders.pay', now()->addDays(30), ['order' => $order->order_number]);
        $this->post($payUrl)->assertRedirect('https://checkout.paystack.com/verify-fail');

        $payment = Payment::query()->sole();
        $this->assertSame('paystack', $payment->provider);

        $callback = $this->get(route('payments.callback', [
            'provider' => 'paystack',
            'reference' => $payment->reference,
        ]));

        $returnUrl = (string) $callback->headers->get('Location');
        $this->assertStringContainsString('payment=verifying', $returnUrl);

        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);

        $this->get($returnUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OrderConfirmation')
                ->where('order.payment.return_state', 'verifying')
                ->where('order.payment.status', 'pending')
                ->where('order.payment.payable', true));
    }

    public function test_callback_with_unknown_reference_returns_home_with_an_error(): void
    {
        $this->get(route('payments.callback', ['provider' => 'fake', 'reference' => 'PAY-NOPE']))
            ->assertRedirect('/')
            ->assertSessionHas('error', 'We could not match that payment return to an order.');
    }

    public function test_viewing_a_lapsed_pending_order_expires_it_and_releases_stock(): void
    {
        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);

        $order->update(['stock_reserved_until' => now()->subMinute()]);

        $this->assertSame(3, $variant->fresh()->stock);

        $this->get($this->signedOrderUrl($order))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OrderConfirmation')
                ->where('order.status', 'expired')
                ->where('order.status_label', 'Reservation expired')
                ->where('order.payment.payable', false)
                ->where('order.payment.pay_url', null));

        $this->assertSame(5, $variant->fresh()->stock);
        $this->assertNotNull($order->fresh()->stock_released_at);
    }

    public function test_release_expired_command_skips_paid_orders(): void
    {
        $variant = $this->makeVariant(['stock' => 5]);

        $lapsed = $this->placeOrder($variant, 1);
        $paid = $this->placeOrder($variant, 1);

        $lapsed->update(['stock_reserved_until' => now()->subMinute()]);
        $paid->update([
            'status' => Order::STATUS_PAID,
            'paid_at' => now(),
            'stock_confirmed_at' => now(),
            'stock_reserved_until' => now()->subMinute(),
        ]);

        $this->artisan('orders:release-expired')->assertSuccessful();

        $this->assertSame(Order::STATUS_EXPIRED, $lapsed->fresh()->status);
        $this->assertSame(Order::STATUS_PAID, $paid->fresh()->status);
        $this->assertSame(4, $variant->fresh()->stock);
    }

    public function test_fake_checkout_page_redirects_back_to_order_when_the_session_expired(): void
    {
        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);

        $payment = $this->startFakePayment($order);

        app(FakePaymentGateway::class)->simulate($payment->reference, 'success');
        // Wipe the fake session state to simulate an expired hosted checkout.
        Cache::forget('payments.fake.'.$payment->reference);

        $this->get(route('payments.fake.checkout', ['reference' => $payment->reference]))
            ->assertRedirect()
            ->assertSessionHas('error', 'This fake payment session has expired. Go back to your order and start payment again.');
    }

    public function test_payments_unavailable_state_disables_pay_button(): void
    {
        $settings = app(StoreSettings::class);
        $settings->set('payments.provider', 'paystack');
        $settings->set('payments.paystack.public_key', null);
        $settings->setSecret('payments.paystack.secret_key', null);

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);

        $this->get($this->signedOrderUrl($order))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OrderConfirmation')
                ->where('order.payment.payable', false)
                ->where('order.payment.pay_url', null)
                ->where('order.payment.payments_enabled', false));
    }
}
