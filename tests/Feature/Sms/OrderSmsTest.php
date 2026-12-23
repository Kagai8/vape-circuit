<?php

namespace Tests\Feature\Sms;

use App\Jobs\SendSmsJob;
use App\Mail\Orders\OrderStatusUpdateMail;
use App\Models\Order;
use App\Models\Payment;
use App\Models\SmsMessage;
use App\Services\Orders\OrderNotifier;
use App\Services\Payments\PaymentNotifier;
use App\Services\Payments\PaymentResult;
use App\Services\Payments\PaymentService;
use App\Services\Settings\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Support\InteractsWithPayments;
use Tests\TestCase;

class OrderSmsTest extends TestCase
{
    use InteractsWithPayments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sms.provider' => 'africastalking',
            'sms.africastalking.username' => 'sandbox',
            'sms.africastalking.api_key' => null,
            'sms.africastalking.environment' => 'sandbox',
            'sms.africastalking.sender_id' => null,
            'sms.notifications.order_placed' => true,
            'sms.notifications.order_status' => true,
        ]);

        Mail::fake();
    }

    private function useLogProvider(): void
    {
        $settings = app(StoreSettings::class);
        $settings->set('sms.provider', 'log');
    }

    public function test_placing_an_order_sends_an_order_placed_sms_with_log_provider(): void
    {
        $this->useLogProvider();

        $order = $this->placeOrder($this->makeVariant());
        $message = SmsMessage::query()->sole();

        $this->assertSame($order->id, $message->order_id);
        $this->assertSame('+254712345678', $message->phone);
        $this->assertSame(SmsMessage::KIND_TRANSACTIONAL, $message->kind);
        $this->assertSame(SmsMessage::STATUS_SENT, $message->status);
        $this->assertSame('log', $message->provider);
        $this->assertNotNull($message->sent_at);
        $this->assertStringContainsString("Order {$order->order_number} received", $message->message);
        $this->assertStringContainsString('KES 5,300', $message->message);
    }

    public function test_order_placed_sms_is_skipped_when_disabled_or_unconfigured(): void
    {
        $this->useLogProvider();
        app(StoreSettings::class)->set('sms.notifications.order_placed', false);

        $this->placeOrder($this->makeVariant());
        $this->assertDatabaseCount('sms_messages', 0);

        app(StoreSettings::class)->set('sms.notifications.order_placed', true);
        app(StoreSettings::class)->set('sms.provider', 'africastalking');
        app(StoreSettings::class)->forget('sms.africastalking.api_key');

        $this->placeOrder($this->makeVariant());
        $this->assertDatabaseCount('sms_messages', 0);
    }

    public function test_order_placed_sms_is_queued_as_a_job_until_it_runs(): void
    {
        $this->useLogProvider();
        Queue::fake();

        $order = $this->placeOrder($this->makeVariant());

        Queue::assertPushed(SendSmsJob::class, function (SendSmsJob $job) use ($order): bool {
            return $job->phone === '+254712345678'
                && $job->orderId === $order->id
                && str_contains($job->message, $order->order_number);
        });
        $this->assertDatabaseCount('sms_messages', 0);
    }

    public function test_dispatch_respects_status_toggle_and_includes_courier_details(): void
    {
        $this->useLogProvider();

        $order = Order::factory()->paid()->create([
            'order_number' => 'VC-SMS-DISPATCH',
            'customer_phone' => '0722 000 111',
            'total' => 4300,
            'courier_name' => 'Speedline Riders',
            'tracking_reference' => 'TRK-778899',
        ]);

        app(StoreSettings::class)->set('sms.notifications.order_status', true);
        app(OrderNotifier::class)->statusChanged($order, Order::STATUS_DISPATCHED);

        $message = SmsMessage::query()->sole();
        $this->assertSame('+254722000111', $message->phone);
        $this->assertSame($order->id, $message->order_id);
        $this->assertStringContainsString('VC-SMS-DISPATCH is on the way', $message->message);
        $this->assertStringContainsString('Courier: Speedline Riders', $message->message);
        $this->assertStringContainsString('Tracking: TRK-778899', $message->message);
        Mail::assertQueued(OrderStatusUpdateMail::class);

        SmsMessage::query()->delete();
        app(StoreSettings::class)->set('sms.notifications.order_status', false);

        app(OrderNotifier::class)->statusChanged($order, Order::STATUS_DELIVERED);
        $this->assertDatabaseCount('sms_messages', 0);
    }

    public function test_delivered_and_cancelled_messages_use_expected_copy(): void
    {
        $this->useLogProvider();

        $order = Order::factory()->paid()->create([
            'order_number' => 'VC-SMS-COPY',
            'customer_phone' => '+254733000222',
        ]);

        app(OrderNotifier::class)->statusChanged($order, Order::STATUS_DELIVERED);
        app(OrderNotifier::class)->statusChanged($order, Order::STATUS_CANCELLED);

        $messages = SmsMessage::query()->orderBy('id')->pluck('message')->all();

        $this->assertCount(2, $messages);
        $this->assertStringContainsString('has been delivered', $messages[0]);
        $this->assertStringContainsString('has been cancelled', $messages[1]);
    }

    public function test_paid_order_sms_is_sent_once_during_payment_settlement(): void
    {
        $this->useLogProvider();
        app(StoreSettings::class)->set('contact.email', 'orders@vapecircuit.co.ke');

        $order = Order::factory()->create([
            'customer_phone' => '+254711000111',
            'total' => 5300,
            'subtotal' => 5000,
            'delivery_fee' => 300,
        ]);

        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'fake',
            'reference' => 'PAY-SMS-ONCE-'.$order->id,
            'amount' => $order->total,
            'currency' => 'KES',
            'status' => Payment::STATUS_PENDING,
        ]);

        $result = new PaymentResult(
            status: PaymentResult::STATUS_SUCCESSFUL,
            reference: $payment->reference,
            amountMinor: Payment::toMinorUnits($payment->amount),
            currency: 'KES',
            gatewayReference: 'FAKE-SMS-1',
            channel: 'card',
            paidAt: now(),
            gatewayResponse: 'Successful',
            metadata: ['order_number' => $order->order_number],
            raw: ['status' => 'success'],
        );

        app(PaymentService::class)->handleResult($payment, $result);

        $messages = SmsMessage::query()->where('order_id', $order->id)->get();
        $this->assertCount(1, $messages);
        $this->assertSame(SmsMessage::STATUS_SENT, $messages[0]->status);
        $this->assertStringContainsString("Payment confirmed for order {$order->order_number}", $messages[0]->message);
        $this->assertStringContainsString('KES 5,300', $messages[0]->message);
    }

    public function test_payment_review_notification_also_sends_sms(): void
    {
        $this->useLogProvider();
        app(StoreSettings::class)->set('contact.email', 'orders@vapecircuit.co.ke');

        $order = Order::factory()->create([
            'order_number' => 'VC-SMS-REVIEW',
            'customer_phone' => '+254711000222',
        ]);

        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'fake',
            'reference' => 'PAY-SMS-REVIEW-'.$order->id,
            'amount' => $order->total,
            'currency' => 'KES',
            'status' => Payment::STATUS_NEEDS_REVIEW,
        ]);

        app(PaymentNotifier::class)->paymentReview($order, $payment, 'Amount mismatch');

        $message = SmsMessage::query()->sole();
        $this->assertSame(SmsMessage::STATUS_SENT, $message->status);
        $this->assertStringContainsString('Payment for order VC-SMS-REVIEW is under review', $message->message);
    }
}
