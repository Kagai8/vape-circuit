<?php

namespace Tests\Feature\Payments;

use App\Mail\Payments\AdminPaidOrderAlert;
use App\Mail\Payments\PaymentConfirmedMail;
use App\Mail\Payments\PaymentReviewAlert;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\InteractsWithPayments;
use Tests\TestCase;

class PaystackIntegrationTest extends TestCase
{
    use InteractsWithPayments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    private function startPaystackPayment(Order $order): Payment
    {
        Http::fake([
            '*/transaction/initialize' => Http::response([
                'status' => true,
                'message' => 'Authorization URL created',
                'data' => [
                    'authorization_url' => 'https://checkout.paystack.com/vc-test-session',
                    'access_code' => 'vc_test_access_code',
                    'reference' => 'ignored-by-gateway',
                ],
            ]),
        ]);

        $payUrl = URL::temporarySignedRoute(
            'orders.pay',
            now()->addDays(30),
            ['order' => $order->order_number],
        );

        $this->post($payUrl)
            ->assertRedirect('https://checkout.paystack.com/vc-test-session');

        return Payment::query()->latest('id')->firstOrFail();
    }

    public function test_paystack_checkout_initialises_a_transaction_and_redirects_to_the_hosted_page(): void
    {
        $this->configurePaystack();

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);

        $payment = $this->startPaystackPayment($order);

        $this->assertSame('paystack', $payment->provider);
        $this->assertSame(Payment::STATUS_PENDING, $payment->status);
        $this->assertSame('PAY-'.$order->order_number.'-', substr($payment->reference, 0, strlen('PAY-'.$order->order_number.'-')));
        $this->assertSame('https://checkout.paystack.com/vc-test-session', $payment->authorization_url);
        $this->assertSame('vc_test_access_code', $payment->gateway_payload['access_code'] ?? null);
        $this->assertSame((float) $order->total, (float) $payment->amount);
        $this->assertSame('KES', $payment->currency);

        Http::assertSent(function (ClientRequest $request) use ($order, $payment): bool {
            $body = $request->data();

            return str_ends_with($request->url(), '/transaction/initialize')
                && $request->hasHeader('Authorization', 'Bearer sk_test_vc_1234567890')
                && $body['email'] === 'wanjiku@example.com'
                && $body['amount'] === 530000
                && $body['currency'] === 'KES'
                && $body['reference'] === $payment->reference
                && $body['callback_url'] === route('payments.callback', ['provider' => 'paystack'])
                && $body['metadata']['order_number'] === $order->order_number
                && (int) $body['metadata']['order_id'] === $order->id;
        });

        // Clicking pay again resumes the same pending attempt instead of opening a second one.
        $this->post(URL::temporarySignedRoute(
            'orders.pay',
            now()->addDays(30),
            ['order' => $order->order_number],
        ))->assertRedirect('https://checkout.paystack.com/vc-test-session');

        $this->assertSame(1, $order->payments()->count());
        Http::assertSentCount(1);
    }

    public function test_paystack_failure_to_initialise_is_reported_and_nothing_is_left_pending(): void
    {
        $this->configurePaystack();

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);

        Http::fake([
            '*/transaction/initialize' => Http::response([
                'status' => false,
                'message' => 'Invalid key',
            ], 401),
        ]);

        $response = $this->post(URL::temporarySignedRoute(
            'orders.pay',
            now()->addDays(30),
            ['order' => $order->order_number],
        ));

        $response->assertRedirect();
        $response->assertSessionHas('error');

        $payment = Payment::query()->where('order_id', $order->id)->firstOrFail();

        $this->assertSame(Payment::STATUS_FAILED, $payment->status);
        $this->assertStringContainsString('could not start a payment with Paystack', (string) $payment->failure_reason);
        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
        $this->assertSame(3, $variant->fresh()->stock);
    }

    public function test_paystack_callback_verifies_success_and_confirms_the_order(): void
    {
        $this->configurePaystack();

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);
        $payment = $this->startPaystackPayment($order);

        Http::fake([
            '*/transaction/verify/*' => Http::response([
                'status' => true,
                'message' => 'Verification successful',
                'data' => $this->paystackVerifyData($payment),
            ]),
        ]);

        $callback = $this->get(route('payments.callback', [
            'provider' => 'paystack',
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
        $this->assertSame('123456789', $payment->provider_transaction_id);
        $this->assertSame('card', $payment->channel);
        $this->assertSame('Successful', $payment->gateway_response);
        $this->assertNotNull($payment->paid_at);

        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'from_status' => Order::STATUS_PENDING_PAYMENT,
            'to_status' => Order::STATUS_PAID,
            'reason' => 'payment_confirmed',
            'source' => 'callback',
        ]);

        Mail::assertQueued(PaymentConfirmedMail::class, 1);
        Mail::assertQueued(AdminPaidOrderAlert::class, 1);
        Mail::assertNotQueued(PaymentReviewAlert::class);

        $this->get($returnUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OrderConfirmation')
                ->where('order.status', 'paid')
                ->where('order.payment.status', 'successful')
                ->where('order.payment.reference', $payment->reference)
                ->where('order.payment.method', 'Card')
                ->where('order.payment.provider_label', 'Paystack')
                ->where('order.payment.return_state', 'success')
                ->where('order.payment.payable', false));
    }

    public function test_paystack_callback_with_failed_verification_leaves_the_order_payable(): void
    {
        $this->configurePaystack();

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);
        $first = $this->startPaystackPayment($order);

        Http::fake([
            '*/transaction/verify/*' => Http::response([
                'status' => true,
                'message' => 'Verification successful',
                'data' => $this->paystackVerifyData($first, [
                    'status' => 'failed',
                    'gateway_response' => 'Declined',
                    'paid_at' => null,
                ]),
            ]),
        ]);

        $callback = $this->get(route('payments.callback', [
            'provider' => 'paystack',
            'reference' => $first->reference,
        ]));

        $returnUrl = (string) $callback->headers->get('Location');
        $this->assertStringContainsString('payment=failed', $returnUrl);

        $order->refresh();
        $first->refresh();

        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->status);
        $this->assertNull($order->paid_at);
        $this->assertSame(3, $variant->fresh()->stock);
        $this->assertSame(Payment::STATUS_FAILED, $first->status);
        $this->assertSame('Declined', $first->failure_reason);

        Mail::assertNotQueued(PaymentConfirmedMail::class);
        Mail::assertNotQueued(AdminPaidOrderAlert::class);
        Mail::assertNotQueued(PaymentReviewAlert::class);

        $this->get($returnUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OrderConfirmation')
                ->where('order.status', 'pending_payment')
                ->where('order.payment.status', 'failed')
                ->where('order.payment.return_state', 'failed')
                ->where('order.payment.payable', true)
                ->whereType('order.payment.pay_url', 'string'));

        // A retry opens a fresh attempt and can still succeed before expiry.
        $second = $this->startPaystackPayment($order);

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(Payment::STATUS_PENDING, $second->status);
    }

    public function test_paystack_callback_with_pending_verification_shows_verifying_state(): void
    {
        $this->configurePaystack();

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);
        $payment = $this->startPaystackPayment($order);

        Http::fake([
            '*/transaction/verify/*' => Http::response([
                'status' => true,
                'message' => 'Verification successful',
                'data' => $this->paystackVerifyData($payment, [
                    'status' => 'ongoing',
                    'gateway_response' => 'Ongoing transaction',
                    'paid_at' => null,
                ]),
            ]),
        ]);

        $callback = $this->get(route('payments.callback', [
            'provider' => 'paystack',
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
                ->where('order.payment.status', 'pending')
                ->where('order.payment.return_state', 'pending')
                ->where('order.payment.payable', true));

        Mail::assertNotQueued(PaymentConfirmedMail::class);
    }

    public function test_signed_charge_success_webhook_settles_the_order_and_duplicate_webhooks_are_idempotent(): void
    {
        $this->configurePaystack();

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);
        $payment = $this->startPaystackPayment($order);

        $payload = $this->paystackWebhookPayload([
            'data' => [
                'reference' => $payment->reference,
                'amount' => 530000,
                'currency' => 'KES',
                'metadata' => ['order_number' => $order->order_number],
                'gateway_response' => 'Successful',
            ],
        ]);

        $this->sendPaystackWebhook($payload)
            ->assertOk()
            ->assertJson(['status' => 'processed', 'outcome' => 'paid']);

        $order->refresh();
        $payment->refresh();

        $this->assertSame(Order::STATUS_PAID, $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertNotNull($order->stock_confirmed_at);
        $this->assertSame(3, $variant->fresh()->stock);
        $this->assertSame(Payment::STATUS_SUCCESSFUL, $payment->status);
        $this->assertSame('900001', $payment->provider_transaction_id);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'to_status' => Order::STATUS_PAID,
            'reason' => 'payment_confirmed',
            'source' => 'webhook',
        ]);

        $event = PaymentWebhookEvent::query()->firstOrFail();
        $this->assertSame('processed', $event->status);
        $this->assertSame($payment->id, $event->payment_id);
        $this->assertNotNull($event->processed_at);

        Mail::assertQueued(PaymentConfirmedMail::class, 1);
        Mail::assertQueued(AdminPaidOrderAlert::class, 1);

        // Exact same webhook delivered again: deduplicated before touching the payment.
        $this->sendPaystackWebhook($payload)
            ->assertOk()
            ->assertJson(['status' => 'duplicate', 'event_status' => 'processed']);

        $this->assertSame(1, PaymentWebhookEvent::query()->count());
        Mail::assertQueued(PaymentConfirmedMail::class, 1);
        Mail::assertQueued(AdminPaidOrderAlert::class, 1);
        $this->assertSame(1, $order->statusHistory()->where('reason', 'payment_confirmed')->count());

        // A second signed event for the same, already-settled payment is also a no-op.
        $secondPayload = $this->paystackWebhookPayload([
            'data' => [
                'id' => 900002,
                'reference' => $payment->reference,
                'amount' => 530000,
                'currency' => 'KES',
                'metadata' => ['order_number' => $order->order_number],
            ],
        ]);

        $this->sendPaystackWebhook($secondPayload)
            ->assertOk()
            ->assertJson(['status' => 'duplicate', 'outcome' => 'duplicate']);

        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);
        $this->assertSame(Payment::STATUS_SUCCESSFUL, $payment->fresh()->status);
        Mail::assertQueued(PaymentConfirmedMail::class, 1);
        Mail::assertQueued(AdminPaidOrderAlert::class, 1);
        Mail::assertNotQueued(PaymentReviewAlert::class);
    }

    public function test_charge_failed_webhook_marks_the_attempt_failed_without_touching_the_order(): void
    {
        $this->configurePaystack();

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);
        $payment = $this->startPaystackPayment($order);

        $payload = $this->paystackWebhookPayload([
            'event' => 'charge.failed',
            'data' => [
                'id' => 900010,
                'status' => 'failed',
                'reference' => $payment->reference,
                'amount' => 530000,
                'currency' => 'KES',
                'gateway_response' => 'Insufficient funds',
                'paid_at' => null,
            ],
        ]);

        $this->sendPaystackWebhook($payload)
            ->assertOk()
            ->assertJson(['status' => 'processed', 'outcome' => 'failed']);

        $order->refresh();
        $payment->refresh();

        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->status);
        $this->assertSame(3, $variant->fresh()->stock);
        $this->assertSame(Payment::STATUS_FAILED, $payment->status);
        $this->assertSame('Insufficient funds', $payment->failure_reason);

        Mail::assertNotQueued(PaymentConfirmedMail::class);
        Mail::assertNotQueued(PaymentReviewAlert::class);
    }

    public function test_invalid_webhook_signature_is_rejected_and_never_stored(): void
    {
        $this->configurePaystack();

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);
        $payment = $this->startPaystackPayment($order);

        $payload = $this->paystackWebhookPayload([
            'data' => [
                'reference' => $payment->reference,
                'amount' => 530000,
                'currency' => 'KES',
                'metadata' => ['order_number' => $order->order_number],
            ],
        ]);

        $this->sendPaystackWebhook($payload, 'wrong-secret-key')
            ->assertStatus(401)
            ->assertJson(['message' => 'Invalid webhook signature.']);

        $this->assertSame(0, PaymentWebhookEvent::query()->count());
        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);

        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $this->call('POST', '/payments/webhook/paystack', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], $raw)->assertStatus(401);

        $this->assertSame(0, PaymentWebhookEvent::query()->count());
        Mail::assertNotQueued(PaymentConfirmedMail::class);
    }

    public function test_amount_mismatch_flags_review_once_and_never_marks_the_order_paid(): void
    {
        $this->configurePaystack();

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);
        $payment = $this->startPaystackPayment($order);

        $payload = $this->paystackWebhookPayload([
            'data' => [
                'id' => 900020,
                'reference' => $payment->reference,
                'amount' => 500000,
                'currency' => 'KES',
                'metadata' => ['order_number' => $order->order_number],
            ],
        ]);

        $this->sendPaystackWebhook($payload)
            ->assertOk()
            ->assertJson(['status' => 'flagged', 'outcome' => 'review']);

        $order->refresh();
        $payment->refresh();

        $this->assertSame(Order::STATUS_PAYMENT_REVIEW, $order->status);
        $this->assertNull($order->paid_at);
        $this->assertNull($order->stock_confirmed_at);
        $this->assertSame(3, $variant->fresh()->stock);
        $this->assertSame(Payment::STATUS_NEEDS_REVIEW, $payment->status);
        $this->assertStringContainsString('Amount mismatch', (string) $payment->review_reason);
        $this->assertStringContainsString('KES 5,000', (string) $payment->review_reason);
        $this->assertStringContainsString('KES 5,300', (string) $payment->review_reason);

        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'from_status' => Order::STATUS_PENDING_PAYMENT,
            'to_status' => Order::STATUS_PAYMENT_REVIEW,
            'reason' => 'payment_mismatch',
        ]);

        $event = PaymentWebhookEvent::query()->firstOrFail();
        $this->assertSame('flagged', $event->status);

        Mail::assertQueued(PaymentReviewAlert::class, 1);
        Mail::assertNotQueued(PaymentConfirmedMail::class);
        Mail::assertNotQueued(AdminPaidOrderAlert::class);

        // A later successful-looking event for this flagged payment must not pay the order or re-alert.
        $repeat = $this->paystackWebhookPayload([
            'data' => [
                'id' => 900021,
                'reference' => $payment->reference,
                'amount' => 530000,
                'currency' => 'KES',
                'metadata' => ['order_number' => $order->order_number],
            ],
        ]);

        $this->sendPaystackWebhook($repeat)
            ->assertOk()
            ->assertJson(['status' => 'duplicate', 'outcome' => 'review']);

        $order->refresh();
        $this->assertSame(Order::STATUS_PAYMENT_REVIEW, $order->status);
        $this->assertNull($order->paid_at);
        $this->assertSame(Payment::STATUS_NEEDS_REVIEW, $payment->fresh()->status);
        Mail::assertQueued(PaymentReviewAlert::class, 1);
        Mail::assertNotQueued(PaymentConfirmedMail::class);
    }

    public function test_currency_mismatch_on_callback_is_flagged_for_review(): void
    {
        $this->configurePaystack();

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);
        $payment = $this->startPaystackPayment($order);

        Http::fake([
            '*/transaction/verify/*' => Http::response([
                'status' => true,
                'message' => 'Verification successful',
                'data' => $this->paystackVerifyData($payment, ['currency' => 'USD']),
            ]),
        ]);

        $callback = $this->get(route('payments.callback', [
            'provider' => 'paystack',
            'reference' => $payment->reference,
        ]));

        $returnUrl = (string) $callback->headers->get('Location');
        $this->assertStringContainsString('payment=review', $returnUrl);

        $order->refresh();
        $payment->refresh();

        $this->assertSame(Order::STATUS_PAYMENT_REVIEW, $order->status);
        $this->assertNull($order->paid_at);
        $this->assertSame(3, $variant->fresh()->stock);
        $this->assertSame(Payment::STATUS_NEEDS_REVIEW, $payment->status);
        $this->assertStringContainsString('Currency mismatch', (string) $payment->review_reason);

        Mail::assertQueued(PaymentReviewAlert::class, 1);
        Mail::assertNotQueued(PaymentConfirmedMail::class);
        Mail::assertNotQueued(AdminPaidOrderAlert::class);

        $this->get($returnUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OrderConfirmation')
                ->where('order.status', 'payment_review')
                ->where('order.payment.return_state', 'review')
                ->where('order.payment.payable', false));
    }

    public function test_reference_mismatch_on_callback_is_flagged_for_review(): void
    {
        $this->configurePaystack();

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);
        $payment = $this->startPaystackPayment($order);

        Http::fake([
            '*/transaction/verify/*' => Http::response([
                'status' => true,
                'message' => 'Verification successful',
                'data' => $this->paystackVerifyData($payment, [
                    'reference' => 'PAY-SOMEONE-ELSE-0001',
                ]),
            ]),
        ]);

        $this->get(route('payments.callback', [
            'provider' => 'paystack',
            'reference' => $payment->reference,
        ]))->assertRedirect();

        $order->refresh();
        $payment->refresh();

        $this->assertSame(Order::STATUS_PAYMENT_REVIEW, $order->status);
        $this->assertNull($order->paid_at);
        $this->assertSame(Payment::STATUS_NEEDS_REVIEW, $payment->status);
        $this->assertStringContainsString('Reference mismatch', (string) $payment->review_reason);
        $this->assertStringContainsString('PAY-SOMEONE-ELSE-0001', (string) $payment->review_reason);

        Mail::assertQueued(PaymentReviewAlert::class, 1);
        Mail::assertNotQueued(PaymentConfirmedMail::class);
    }

    public function test_metadata_order_mismatch_is_flagged_for_review(): void
    {
        $this->configurePaystack();

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);
        $payment = $this->startPaystackPayment($order);

        $payload = $this->paystackWebhookPayload([
            'data' => [
                'id' => 900030,
                'reference' => $payment->reference,
                'amount' => 530000,
                'currency' => 'KES',
                'metadata' => ['order_number' => 'VC-000000-OTHER1'],
            ],
        ]);

        $this->sendPaystackWebhook($payload)
            ->assertOk()
            ->assertJson(['status' => 'flagged', 'outcome' => 'review']);

        $order->refresh();
        $payment->refresh();

        $this->assertSame(Order::STATUS_PAYMENT_REVIEW, $order->status);
        $this->assertNull($order->paid_at);
        $this->assertSame(Payment::STATUS_NEEDS_REVIEW, $payment->status);
        $this->assertStringContainsString('Order metadata mismatch', (string) $payment->review_reason);
        $this->assertStringContainsString('VC-000000-OTHER1', (string) $payment->review_reason);

        Mail::assertQueued(PaymentReviewAlert::class, 1);
        Mail::assertNotQueued(PaymentConfirmedMail::class);
    }

    public function test_unknown_reference_and_unhandled_event_types_are_ignored(): void
    {
        $this->configurePaystack();

        $this->sendPaystackWebhook($this->paystackWebhookPayload())
            ->assertOk()
            ->assertJson(['status' => 'ignored', 'outcome' => 'ignored']);

        $this->sendPaystackWebhook($this->paystackWebhookPayload([
            'event' => 'transfer.success',
            'data' => ['id' => 900040, 'reference' => 'TRF-1'],
        ]))->assertOk()
            ->assertJson(['status' => 'ignored', 'outcome' => 'ignored']);

        $this->assertSame(2, PaymentWebhookEvent::query()->count());
        $this->assertSame(2, PaymentWebhookEvent::query()->where('status', 'ignored')->count());
        Mail::assertNothingQueued();
    }
}
