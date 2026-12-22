<?php

namespace Tests\Feature\Payments;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\Setting;
use App\Services\Checkout\OrderReservationService;
use App\Services\Payments\FakePaymentGateway;
use App\Services\Payments\InvalidWebhookSignatureException;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\PaymentRequest;
use App\Services\Payments\PaymentService;
use App\Services\Payments\PaymentSession;
use App\Services\Payments\PaymentWebhook;
use App\Services\Payments\PaystackGateway;
use App\Services\Settings\StoreSettings;
use App\Support\Kes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\Support\InteractsWithPayments;
use Tests\TestCase;

class PaymentDomainTest extends TestCase
{
    use InteractsWithPayments;
    use RefreshDatabase;

    public function test_placing_an_order_records_initial_status_history(): void
    {
        $variant = $this->makeVariant();
        $order = $this->placeOrder($variant);

        $entry = $order->statusHistory()->sole();

        $this->assertNull($entry->from_status);
        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $entry->to_status);
        $this->assertSame('order_placed', $entry->reason);
        $this->assertSame(OrderStatusHistory::SOURCE_CHECKOUT, $entry->source);
        $this->assertSame('Order placed', $entry->reasonLabel());
    }

    public function test_payment_amount_conversion_round_trips_minor_units(): void
    {
        $this->assertSame(530000, Payment::toMinorUnits(5300.0));
        $this->assertSame(250050, Payment::toMinorUnits('2500.50'));
        $this->assertSame(5300.0, Payment::fromMinorUnits(530000));
        $this->assertSame(0.0, Payment::fromMinorUnits(0));
    }

    public function test_payment_state_helpers_and_labels(): void
    {
        $payment = new Payment([
            'status' => Payment::STATUS_SUCCESSFUL,
            'amount' => 5300,
            'refunded_amount' => 300,
            'channel' => 'mobile_money',
        ]);

        $this->assertTrue($payment->hasCapturedFunds());
        $this->assertSame(5000.0, $payment->refundableAmount());
        $this->assertSame('Mobile money', $payment->methodLabel());
        $this->assertSame('Successful', $payment->statusLabel());

        $pending = new Payment(['status' => Payment::STATUS_PENDING, 'amount' => 100]);
        $this->assertFalse($pending->hasCapturedFunds());
        $this->assertSame(0.0, $pending->refundableAmount());
        $this->assertNull($pending->methodLabel());
    }

    public function test_paystack_credentials_are_stored_encrypted_and_mode_is_detected(): void
    {
        $settings = app(StoreSettings::class);

        $this->assertSame('fake', $settings->paymentProvider());
        $this->assertTrue($settings->payments()['configured']);

        $settings->set('payments.provider', 'paystack');
        $this->assertFalse($settings->payments()['configured']);

        $settings->set('payments.paystack.public_key', 'pk_test_abc123456');
        $settings->setSecret('payments.paystack.secret_key', 'sk_test_secret987654');

        $raw = Setting::query()->where('key', 'payments.paystack.secret_key')->sole()->value;
        $this->assertIsArray($raw);
        $this->assertArrayHasKey('encrypted', $raw);
        $this->assertStringNotContainsString('sk_test_secret987654', json_encode($raw));

        $fresh = app(StoreSettings::class);
        $status = $fresh->paystackStatus();

        $this->assertTrue($fresh->payments()['configured']);
        $this->assertTrue($status['configured']);
        $this->assertSame('test', $status['mode']);
        $this->assertSame('sk_test_secret987654', $fresh->paystackSecretKey());
        $this->assertSame('••••7654', $status['secret_key_hint']);
        $this->assertSame('settings', $status['secret_source']);
        $this->assertSame('settings', $status['public_source']);

        $fresh->setSecret('payments.paystack.secret_key', null);
        $this->assertNull(app(StoreSettings::class)->paystackSecretKey());
        $this->assertFalse(app(StoreSettings::class)->payments()['configured']);
        $this->assertSame('unknown', StoreSettings::paystackMode(null));
        $this->assertSame('live', StoreSettings::paystackMode('sk_live_123'));
        $this->assertSame('test', StoreSettings::paystackMode('sk_test_123'));
    }

    public function test_paystack_falls_back_to_env_credentials_when_settings_are_empty(): void
    {
        config([
            'payments.provider' => 'paystack',
            'payments.paystack.public_key' => 'pk_test_envkey',
            'payments.paystack.secret_key' => 'sk_test_envsecret',
        ]);

        $settings = app(StoreSettings::class);
        $status = $settings->paystackStatus();

        $this->assertSame('paystack', $settings->paymentProvider());
        $this->assertTrue($status['configured']);
        $this->assertSame('test', $status['mode']);
        $this->assertSame('env', $status['secret_source']);
        $this->assertSame('env', $status['public_source']);
    }

    public function test_gateway_manager_resolves_providers_and_rejects_unknown_ones(): void
    {
        $manager = app(PaymentGatewayManager::class);

        $this->assertInstanceOf(FakePaymentGateway::class, $manager->current());
        $this->assertInstanceOf(PaystackGateway::class, $manager->for('paystack'));
        $this->assertSame('Paystack', $manager->providerLabel('paystack'));

        $this->expectException(\InvalidArgumentException::class);
        $manager->for('mystery-pay');
    }

    public function test_fake_gateway_initializes_and_verifies_each_outcome(): void
    {
        $gateway = app(FakePaymentGateway::class);
        $reference = 'PAY-FAKE-TEST-1';

        $session = $gateway->initialize(new PaymentRequest(
            reference: $reference,
            amount: 5300.0,
            currency: 'KES',
            email: 'wanjiku@example.com',
            callbackUrl: 'http://localhost/payments/callback/fake',
            metadata: ['order_number' => 'VC-1'],
            customerName: 'Wanjiku Njoroge',
        ));

        $this->assertInstanceOf(PaymentSession::class, $session);
        $this->assertSame($reference, $session->reference);
        $this->assertStringContainsString('/payments/fake/checkout/'.$reference, $session->authorizationUrl);
        $this->assertStringStartsWith('fake_', (string) $session->accessCode);

        $result = $gateway->verify($reference);
        $this->assertTrue($result->isSuccessful());
        $this->assertSame(530000, $result->amountMinor);
        $this->assertSame('KES', $result->currency);
        $this->assertSame('VC-1', $result->metadata['order_number']);
        $this->assertStringStartsWith('FAKE-', (string) $result->gatewayReference);

        $this->assertTrue($gateway->simulate($reference, 'failed'));
        $failed = $gateway->verify($reference);
        $this->assertTrue($failed->isFailed());
        $this->assertSame('Declined by fake gateway', $failed->gatewayResponse);

        $this->assertTrue($gateway->simulate($reference, 'cancelled'));
        $cancelled = $gateway->verify($reference);
        $this->assertTrue($cancelled->isFailed());
        $this->assertSame('Payment cancelled by customer', $cancelled->gatewayResponse);

        $this->assertTrue($gateway->simulate($reference, 'pending'));
        $pending = $gateway->verify($reference);
        $this->assertTrue($pending->isPending());

        $this->assertFalse($gateway->simulate('PAY-UNKNOWN', 'success'));
        $this->expectException(PaymentGatewayException::class);
        $gateway->verify('PAY-UNKNOWN');
    }

    public function test_fake_gateway_webhook_requires_a_valid_signature(): void
    {
        $gateway = app(FakePaymentGateway::class);
        $payload = json_encode([
            'id' => 'evt_fake_1',
            'event' => 'charge.success',
            'data' => [
                'reference' => 'PAY-FAKE-WH-1',
                'amount' => 530000,
                'currency' => 'KES',
                'channel' => 'card',
                'status' => 'success',
            ],
        ], JSON_THROW_ON_ERROR);

        $secret = (string) config('payments.fake.webhook_secret');

        $valid = Request::create('/payments/webhook/fake', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_FAKE_SIGNATURE' => hash_hmac('sha256', $payload, $secret),
        ], $payload);

        $webhook = $gateway->webhook($valid);
        $this->assertSame('evt_fake_1', $webhook->eventId);
        $this->assertSame(PaymentWebhook::STATUS_SUCCESSFUL, $webhook->status);
        $this->assertSame('PAY-FAKE-WH-1', $webhook->reference);
        $this->assertSame(530000, $webhook->amountMinor);

        $invalid = Request::create('/payments/webhook/fake', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_FAKE_SIGNATURE' => 'not-valid',
        ], $payload);

        $this->expectException(InvalidWebhookSignatureException::class);
        $gateway->webhook($invalid);
    }

    public function test_paystack_gateway_initializes_transactions_with_minor_units_and_metadata(): void
    {
        $this->configurePaystack();

        Http::fake([
            'https://api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'message' => 'Authorization URL created',
                'data' => [
                    'authorization_url' => 'https://checkout.paystack.com/abc123',
                    'access_code' => 'abc123',
                    'reference' => 'PAY-VC-1-ABC123',
                ],
            ], 200),
        ]);

        $result = app(PaymentGatewayManager::class)->current()->initialize(new PaymentRequest(
            reference: 'PAY-VC-1-ABC123',
            amount: 5300.5,
            currency: 'KES',
            email: 'wanjiku@example.com',
            callbackUrl: 'http://localhost/payments/callback/paystack',
            metadata: ['order_number' => 'VC-261222-ABC123'],
            customerName: 'Wanjiku Njoroge',
        ));

        $this->assertSame('https://checkout.paystack.com/abc123', $result->authorizationUrl);
        $this->assertSame('abc123', $result->accessCode);

        Http::assertSent(function ($request): bool {
            $data = $request->data();

            return $request->url() === 'https://api.paystack.co/transaction/initialize'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer sk_test_vc_1234567890')
                && $data['email'] === 'wanjiku@example.com'
                && $data['amount'] === 530050
                && $data['currency'] === 'KES'
                && $data['reference'] === 'PAY-VC-1-ABC123'
                && $data['callback_url'] === 'http://localhost/payments/callback/paystack'
                && $data['metadata']['order_number'] === 'VC-261222-ABC123';
        });
    }

    public function test_paystack_gateway_surfaces_initialize_failures(): void
    {
        $this->configurePaystack();

        Http::fake([
            'https://api.paystack.co/transaction/initialize' => Http::response([
                'status' => false,
                'message' => 'Invalid key',
            ], 401),
        ]);

        $this->expectException(PaymentGatewayException::class);
        $this->expectExceptionMessage('We could not start a payment with Paystack right now. Please try again.');

        app(PaymentGatewayManager::class)->current()->initialize(new PaymentRequest(
            reference: 'PAY-VC-2-DEF456',
            amount: 5300.0,
            currency: 'KES',
            email: 'wanjiku@example.com',
            callbackUrl: 'http://localhost/payments/callback/paystack',
        ));
    }

    public function test_paystack_gateway_verifies_success_failed_and_pending_statuses(): void
    {
        $this->configurePaystack();

        Http::fake([
            'https://api.paystack.co/transaction/verify/*' => Http::sequence()
                ->push(['status' => true, 'data' => [
                    'id' => 111,
                    'status' => 'success',
                    'reference' => 'PAY-VC-3-AAA',
                    'amount' => 530000,
                    'currency' => 'kes',
                    'channel' => 'card',
                    'paid_at' => '2026-12-22T10:00:00.000Z',
                    'gateway_response' => 'Successful',
                    'metadata' => ['order_number' => 'VC-3'],
                ]])
                ->push(['status' => true, 'data' => [
                    'id' => 112,
                    'status' => 'abandoned',
                    'reference' => 'PAY-VC-3-BBB',
                    'amount' => 530000,
                    'currency' => 'KES',
                ]])
                ->push(['status' => true, 'data' => [
                    'id' => 113,
                    'status' => 'ongoing',
                    'reference' => 'PAY-VC-3-CCC',
                    'amount' => 530000,
                    'currency' => 'KES',
                ]]),
        ]);

        $gateway = app(PaymentGatewayManager::class)->current();

        $success = $gateway->verify('PAY-VC-3-AAA');
        $this->assertTrue($success->isSuccessful());
        $this->assertSame(530000, $success->amountMinor);
        $this->assertSame('KES', $success->currency);
        $this->assertSame('card', $success->channel);
        $this->assertSame('VC-3', $success->metadata['order_number']);
        $this->assertNotNull($success->paidAt);

        $failed = $gateway->verify('PAY-VC-3-BBB');
        $this->assertTrue($failed->isFailed());

        $pending = $gateway->verify('PAY-VC-3-CCC');
        $this->assertTrue($pending->isPending());

        Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/transaction/verify/PAY-VC-3-AAA'));
    }

    public function test_paystack_webhook_signature_and_payload_mapping(): void
    {
        $this->configurePaystack();
        $gateway = app(PaystackGateway::class);

        $payload = json_encode([
            'event' => 'charge.success',
            'data' => [
                'id' => 555,
                'status' => 'success',
                'reference' => 'PAY-VC-4-AAA',
                'amount' => 530000,
                'currency' => 'kes',
                'channel' => 'mobile_money',
                'paid_at' => '2026-12-22T10:00:00.000Z',
                'gateway_response' => 'Successful',
                'metadata' => ['order_number' => 'VC-4'],
            ],
        ], JSON_THROW_ON_ERROR);

        $request = Request::create('/payments/webhook/paystack', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $payload, 'sk_test_vc_1234567890'),
        ], $payload);

        $webhook = $gateway->webhook($request);

        $this->assertSame(hash('sha256', $payload), $webhook->eventId);
        $this->assertSame('charge.success', $webhook->type);
        $this->assertSame(PaymentWebhook::STATUS_SUCCESSFUL, $webhook->status);
        $this->assertSame('PAY-VC-4-AAA', $webhook->reference);
        $this->assertSame(530000, $webhook->amountMinor);
        $this->assertSame('KES', $webhook->currency);
        $this->assertSame('555', $webhook->gatewayReference);
        $this->assertSame('mobile_money', $webhook->channel);
        $this->assertSame('VC-4', $webhook->metadata['order_number']);

        $ignoredPayload = json_encode(['event' => 'customeridentification.success', 'data' => []], JSON_THROW_ON_ERROR);
        $ignoredRequest = Request::create('/payments/webhook/paystack', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $ignoredPayload, 'sk_test_vc_1234567890'),
        ], $ignoredPayload);

        $this->assertTrue($gateway->webhook($ignoredRequest)->isIgnored());

        $badRequest = Request::create('/payments/webhook/paystack', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $payload, 'sk_test_wrong'),
        ], $payload);

        $this->expectException(InvalidWebhookSignatureException::class);
        $gateway->webhook($badRequest);
    }

    public function test_begin_payment_reuses_an_existing_pending_attempt_and_refuses_settled_orders(): void
    {
        $variant = $this->makeVariant();
        $order = $this->placeOrder($variant);
        $service = app(PaymentService::class);

        $first = $service->beginPayment($order);
        $second = $service->beginPayment($order->fresh());

        $this->assertSame($first->id, $second->id);
        $this->assertSame('fake', $first->provider);
        $this->assertSame(Payment::STATUS_PENDING, $first->status);
        $this->assertEquals(5300.0, (float) $first->amount);
        $this->assertSame('KES', $first->currency);
        $this->assertStringStartsWith('PAY-'.$order->order_number.'-', $first->reference);
        $this->assertStringContainsString('/payments/fake/checkout/'.$first->reference, (string) $first->authorization_url);
        $this->assertDatabaseCount('payments', 1);

        $order->update(['status' => Order::STATUS_PAID]);

        $this->expectException(ValidationException::class);
        $service->beginPayment($order->fresh());
    }

    public function test_expired_domain_orders_query_and_reservation_service_releases_stock(): void
    {
        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);

        $this->assertSame(3, $variant->fresh()->stock);

        $order->update(['stock_reserved_until' => now()->subMinute()]);

        $released = app(OrderReservationService::class)->releaseExpired();

        $this->assertSame(1, $released);
        $this->assertSame(Order::STATUS_EXPIRED, $order->fresh()->status);
        $this->assertNotNull($order->fresh()->stock_released_at);
        $this->assertSame(5, $variant->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_variant_id' => $variant->id,
            'reason' => 'order_expired',
            'quantity' => 2,
        ]);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'from_status' => Order::STATUS_PENDING_PAYMENT,
            'to_status' => Order::STATUS_EXPIRED,
            'reason' => 'reservation_expired',
        ]);

        // A second sweep must be a no-op.
        $this->assertSame(0, app(OrderReservationService::class)->releaseExpired());
        $this->assertSame(5, $variant->fresh()->stock);
    }

    public function test_payment_webhook_event_is_final_after_processing(): void
    {
        $event = new PaymentWebhookEvent(['status' => PaymentWebhookEvent::STATUS_RECEIVED]);
        $this->assertFalse($event->isFinal());

        $event->status = PaymentWebhookEvent::STATUS_PROCESSED;
        $this->assertTrue($event->isFinal());

        $event->status = PaymentWebhookEvent::STATUS_FAILED;
        $this->assertFalse($event->isFinal());
    }

    public function test_kes_helper_formats_currency(): void
    {
        $this->assertSame('KES 5,300', Kes::format(5300));
    }
}
