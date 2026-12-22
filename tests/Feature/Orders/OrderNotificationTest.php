<?php

namespace Tests\Feature\Orders;

use App\Mail\Orders\OrderStatusUpdateMail;
use App\Mail\Payments\AdminPaidOrderAlert;
use App\Mail\Payments\PaymentConfirmedMail;
use App\Mail\Payments\PaymentReviewAlert;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\PaymentResult;
use App\Services\Payments\PaymentService;
use App\Services\Settings\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Tests\Support\InteractsWithPayments;
use Tests\TestCase;

class OrderNotificationTest extends TestCase
{
    use InteractsWithPayments;
    use RefreshDatabase;

    private const ADMIN_EMAIL = 'orders@vapecircuit.co.ke';

    protected function setUp(): void
    {
        parent::setUp();

        app(StoreSettings::class)->set('contact.email', self::ADMIN_EMAIL);
    }

    private function actor(string $name = 'Amina Otieno'): User
    {
        return User::factory()->create(['name' => $name]);
    }

    private function createPendingPayment(Order $order, ?float $amount = null): Payment
    {
        return Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'fake',
            'reference' => 'PAY-'.$order->order_number.'-'.strtoupper(substr(md5((string) $order->id.($amount ?? $order->total).uniqid('', true)), 0, 6)),
            'amount' => $amount ?? $order->total,
            'currency' => 'KES',
            'status' => Payment::STATUS_PENDING,
        ]);
    }

    private function successfulResult(Payment $payment, ?int $amountMinor = null): PaymentResult
    {
        $payment->loadMissing('order');

        return new PaymentResult(
            status: PaymentResult::STATUS_SUCCESSFUL,
            reference: $payment->reference,
            amountMinor: $amountMinor ?? Payment::toMinorUnits($payment->amount),
            currency: 'KES',
            gatewayReference: 'FAKE-5501',
            channel: 'card',
            paidAt: now(),
            gatewayResponse: 'Successful',
            metadata: ['order_number' => $payment->order->order_number],
            raw: ['status' => 'success'],
        );
    }

    private function settle(Order $order): Payment
    {
        $payment = $this->createPendingPayment($order);

        app(PaymentService::class)->handleResult($payment, $this->successfulResult($payment));

        return $payment->fresh();
    }

    private function resetMail(): void
    {
        Mail::fake();
    }

    private function assertQueuedTimes(string $mailable, int $count): void
    {
        $this->assertCount($count, Mail::queued($mailable));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function renderableOrder(array $overrides = []): Order
    {
        $order = Order::factory()->create(array_merge([
            'customer_name' => 'Wanjiku Njoroge',
            'customer_email' => 'wanjiku@example.com',
            'customer_phone' => '+254712345678',
            'subtotal' => 5000,
            'delivery_fee' => 300,
            'total' => 5300,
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
                'eta_label' => '30–60 min',
            ],
        ], $overrides));

        $order->items()->create([
            'product_name' => 'Nebula Core Pod Kit',
            'variant_name' => 'Menthol 20mg',
            'sku' => 'VC-NEB-001',
            'unit_price' => 2500,
            'quantity' => 2,
            'line_total' => 5000,
            'snapshot' => [],
        ]);

        return $order;
    }

    private function signedOrderUrl(Order $order): string
    {
        return URL::temporarySignedRoute(
            'orders.show',
            now()->addDays(30),
            ['order' => $order->order_number],
            absolute: true,
        );
    }

    public function test_payment_confirmation_notifies_customer_and_admin_exactly_once(): void
    {
        $variant = $this->makeVariant(['stock' => 10]);
        $order = $this->placeOrder($variant, 2);
        $this->resetMail();

        $payment = $this->createPendingPayment($order);
        $service = app(PaymentService::class);
        $outcome = $service->handleResult($payment, $this->successfulResult($payment));

        $this->assertSame('paid', $outcome->status);

        Mail::assertQueued(PaymentConfirmedMail::class, function (PaymentConfirmedMail $mail) use ($order, $payment): bool {
            return $mail->hasTo('wanjiku@example.com')
                && $mail->order->is($order)
                && $mail->payment->is($payment)
                && $mail->envelope()->subject === "Payment received for order {$order->order_number}"
                && str_contains($mail->orderUrl, 'signature=');
        });
        Mail::assertQueued(AdminPaidOrderAlert::class, function (AdminPaidOrderAlert $mail) use ($order, $payment): bool {
            return $mail->hasTo(self::ADMIN_EMAIL)
                && $mail->order->is($order)
                && $mail->payment->is($payment)
                && $mail->envelope()->subject === "Paid order {$order->order_number} — ready to fulfil";
        });
        Mail::assertNotQueued(OrderStatusUpdateMail::class);
        Mail::assertNotQueued(PaymentReviewAlert::class);
        $this->assertQueuedTimes(PaymentConfirmedMail::class, 1);
        $this->assertQueuedTimes(AdminPaidOrderAlert::class, 1);
        Mail::assertQueuedCount(2);

        // Replaying the same settlement must not send a second email to anyone.
        $duplicate = $service->handleResult($payment->fresh(), $this->successfulResult($payment));

        $this->assertSame('duplicate', $duplicate->status);

        $this->assertQueuedTimes(PaymentConfirmedMail::class, 1);
        $this->assertQueuedTimes(AdminPaidOrderAlert::class, 1);
        Mail::assertNotQueued(OrderStatusUpdateMail::class);
        Mail::assertNotQueued(PaymentReviewAlert::class);
        Mail::assertQueuedCount(2);
    }

    public function test_processing_dispatched_and_delivered_each_email_the_customer_once(): void
    {
        $variant = $this->makeVariant(['stock' => 10]);
        $order = $this->placeOrder($variant, 2);
        $this->settle($order);
        $order->refresh();
        $service = app(PaymentService::class);
        $actor = $this->actor();

        // Processing
        $this->resetMail();

        $service->updateStatus($order, Order::STATUS_PROCESSING, $actor, 'Packing now');

        Mail::assertQueued(OrderStatusUpdateMail::class, function (OrderStatusUpdateMail $mail) use ($order): bool {
            return $mail->hasTo('wanjiku@example.com')
                && $mail->order->is($order)
                && $mail->status === Order::STATUS_PROCESSING
                && $mail->note === 'Packing now'
                && $mail->envelope()->subject === "Order {$order->order_number} is being prepared"
                && str_contains($mail->orderUrl, 'orders/'.$order->order_number)
                && str_contains($mail->orderUrl, 'signature=');
        });
        $this->assertQueuedTimes(OrderStatusUpdateMail::class, 1);
        Mail::assertNotQueued(PaymentConfirmedMail::class);
        Mail::assertNotQueued(AdminPaidOrderAlert::class);
        Mail::assertNotQueued(PaymentReviewAlert::class);
        Mail::assertQueuedCount(1);

        // Dispatched
        $this->resetMail();
        $order->refresh();

        $service->updateStatus($order, Order::STATUS_DISPATCHED, $actor, 'With Glovo', [
            'courier_name' => 'Glovo Couriers',
            'tracking_reference' => 'GLV-12345',
        ]);

        Mail::assertQueued(OrderStatusUpdateMail::class, function (OrderStatusUpdateMail $mail) use ($order): bool {
            return $mail->hasTo('wanjiku@example.com')
                && $mail->order->is($order)
                && $mail->status === Order::STATUS_DISPATCHED
                && $mail->order->courier_name === 'Glovo Couriers'
                && $mail->order->tracking_reference === 'GLV-12345'
                && $mail->note === 'With Glovo'
                && $mail->envelope()->subject === "Order {$order->order_number} has been dispatched";
        });
        $this->assertQueuedTimes(OrderStatusUpdateMail::class, 1);
        Mail::assertNotQueued(PaymentConfirmedMail::class);
        Mail::assertNotQueued(AdminPaidOrderAlert::class);
        Mail::assertQueuedCount(1);

        // Delivered
        $this->resetMail();
        $order->refresh();

        $service->updateStatus($order, Order::STATUS_DELIVERED, $actor, 'Received at reception', [
            'delivered_to' => 'Wanjiku N.',
        ]);

        Mail::assertQueued(OrderStatusUpdateMail::class, function (OrderStatusUpdateMail $mail) use ($order): bool {
            return $mail->hasTo('wanjiku@example.com')
                && $mail->order->is($order)
                && $mail->status === Order::STATUS_DELIVERED
                && $mail->order->delivered_to === 'Wanjiku N.'
                && $mail->note === 'Received at reception'
                && $mail->envelope()->subject === "Order {$order->order_number} has been delivered";
        });
        $this->assertQueuedTimes(OrderStatusUpdateMail::class, 1);
        Mail::assertNotQueued(PaymentConfirmedMail::class);
        Mail::assertNotQueued(AdminPaidOrderAlert::class);
        Mail::assertQueuedCount(1);

        // Invalid transition sends nothing.
        $this->resetMail();

        try {
            $service->updateStatus($order->fresh(), Order::STATUS_PROCESSING, $actor);
            $this->fail('Expected an invalid transition to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('cannot be manually moved from Delivered to Processing', $exception->getMessage());
        }

        Mail::assertNothingQueued();
    }

    public function test_manual_paid_transition_notifies_without_duplicating_payment_confirmation(): void
    {
        $actor = $this->actor();

        // Manual review -> paid with a stored payment: settles the payment and sends the payment confirmation pair.
        $reviewOrder = Order::factory()->paymentReview()->create([
            'order_number' => 'VC-261222-RVPAID',
            'total' => 2800,
            'subtotal' => 2500,
            'delivery_fee' => 300,
        ]);
        $reviewPayment = Payment::query()->create([
            'order_id' => $reviewOrder->id,
            'provider' => 'fake',
            'reference' => 'PAY-VC-261222-RVPAID-01',
            'amount' => 2800,
            'currency' => 'KES',
            'status' => Payment::STATUS_NEEDS_REVIEW,
            'channel' => 'card',
            'review_reason' => 'Amount mismatch.',
        ]);

        $this->resetMail();

        app(PaymentService::class)->updateStatus($reviewOrder, Order::STATUS_PAID, $actor, 'Verified with provider');

        Mail::assertQueued(PaymentConfirmedMail::class, function (PaymentConfirmedMail $mail) use ($reviewOrder, $reviewPayment): bool {
            return $mail->hasTo((string) $reviewOrder->customer_email)
                && $mail->order->is($reviewOrder)
                && $mail->payment->is($reviewPayment);
        });
        Mail::assertQueued(AdminPaidOrderAlert::class, fn (AdminPaidOrderAlert $mail): bool => $mail->hasTo(self::ADMIN_EMAIL));
        $this->assertQueuedTimes(PaymentConfirmedMail::class, 1);
        $this->assertQueuedTimes(AdminPaidOrderAlert::class, 1);
        Mail::assertNotQueued(OrderStatusUpdateMail::class);
        Mail::assertQueuedCount(2);

        // Manual review -> paid with no stored payment: sends a single paid status update instead.
        $noPaymentOrder = Order::factory()->paymentReview()->create([
            'order_number' => 'VC-261222-NOPAY1',
            'total' => 2800,
        ]);

        $this->resetMail();

        app(PaymentService::class)->updateStatus($noPaymentOrder, Order::STATUS_PAID, $actor, 'Marked paid manually');

        Mail::assertQueued(OrderStatusUpdateMail::class, function (OrderStatusUpdateMail $mail) use ($noPaymentOrder): bool {
            return $mail->hasTo((string) $noPaymentOrder->customer_email)
                && $mail->status === Order::STATUS_PAID
                && $mail->envelope()->subject === "Order {$noPaymentOrder->order_number} is confirmed and paid";
        });
        $this->assertQueuedTimes(OrderStatusUpdateMail::class, 1);
        Mail::assertNotQueued(PaymentConfirmedMail::class);
        Mail::assertNotQueued(AdminPaidOrderAlert::class);
        Mail::assertQueuedCount(1);
    }

    public function test_cancellation_emails_the_customer_once_and_never_alerts_admin_as_paid(): void
    {
        // Unpaid pending order.
        $variant = $this->makeVariant(['stock' => 10]);
        $pending = $this->placeOrder($variant, 2);
        $this->resetMail();
        $service = app(PaymentService::class);
        $actor = $this->actor();

        $service->cancel($pending, $actor, 'Customer requested cancellation');

        Mail::assertQueued(OrderStatusUpdateMail::class, function (OrderStatusUpdateMail $mail) use ($pending): bool {
            return $mail->hasTo('wanjiku@example.com')
                && $mail->order->is($pending)
                && $mail->status === Order::STATUS_CANCELLED
                && $mail->note === 'Customer requested cancellation'
                && $mail->envelope()->subject === "Order {$pending->order_number} has been cancelled";
        });
        $this->assertQueuedTimes(OrderStatusUpdateMail::class, 1);
        Mail::assertNotQueued(PaymentConfirmedMail::class);
        Mail::assertNotQueued(AdminPaidOrderAlert::class);
        Mail::assertNotQueued(PaymentReviewAlert::class);
        Mail::assertQueuedCount(1);

        // Cancelling again is rejected and sends no duplicate.
        $this->resetMail();

        try {
            $service->cancel($pending->fresh(), $actor, 'Again');
            $this->fail('Expected a second cancellation to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('cannot be cancelled while it is Cancelled', $exception->getMessage());
        }

        Mail::assertNothingQueued();

        // Paid order: still a single cancellation email, with no duplicate payment confirmation.
        $paidVariant = $this->makeVariant(['stock' => 10]);
        $paid = $this->placeOrder($paidVariant, 1);
        $this->settle($paid);
        $paid->refresh();
        $this->resetMail();

        $service->cancel($paid, $actor, 'Item damaged');

        Mail::assertQueued(OrderStatusUpdateMail::class, function (OrderStatusUpdateMail $mail) use ($paid): bool {
            return $mail->hasTo('wanjiku@example.com')
                && $mail->status === Order::STATUS_CANCELLED
                && $mail->note === 'Item damaged'
                && $mail->order->is($paid);
        });
        $this->assertQueuedTimes(OrderStatusUpdateMail::class, 1);
        Mail::assertNotQueued(PaymentConfirmedMail::class);
        Mail::assertNotQueued(AdminPaidOrderAlert::class);
        Mail::assertQueuedCount(1);
    }

    public function test_payment_review_alerts_admin_once_for_mismatch_and_duplicate_payments(): void
    {
        $variant = $this->makeVariant(['price' => 2500, 'stock' => 10]);
        $order = $this->placeOrder($variant, 2); // total KES 5,300
        $this->resetMail();

        $payment = $this->createPendingPayment($order, 5300);
        $service = app(PaymentService::class);

        // Gateway reports KES 5,000 for a KES 5,300 order -> flagged for review.
        $outcome = $service->handleResult($payment, $this->successfulResult($payment, 500000));

        $this->assertSame('review', $outcome->status);

        Mail::assertQueued(PaymentReviewAlert::class, function (PaymentReviewAlert $mail) use ($order): bool {
            return $mail->hasTo(self::ADMIN_EMAIL)
                && $mail->order->is($order)
                && $mail->envelope()->subject === "URGENT: Payment review needed — order {$order->order_number}";
        });
        $this->assertQueuedTimes(PaymentReviewAlert::class, 1);
        Mail::assertNotQueued(PaymentConfirmedMail::class);
        Mail::assertNotQueued(AdminPaidOrderAlert::class);
        Mail::assertNotQueued(OrderStatusUpdateMail::class);
        Mail::assertQueuedCount(1);

        // Replaying the review event does not email the admin again.
        $replay = $service->handleResult($payment->fresh(), $this->successfulResult($payment, 500000));

        $this->assertSame('review', $replay->status);
        $this->assertFalse($replay->notify);
        $this->assertQueuedTimes(PaymentReviewAlert::class, 1);
        Mail::assertQueuedCount(1);

        // A second successful payment on an already-paid order also raises one admin review alert.
        $paidVariant = $this->makeVariant(['stock' => 10]);
        $paidOrder = $this->placeOrder($paidVariant, 1);
        $this->settle($paidOrder);
        $this->resetMail();

        $extra = $this->createPendingPayment($paidOrder->fresh());
        $duplicate = $service->handleResult($extra, $this->successfulResult($extra));

        $this->assertSame('review', $duplicate->status);
        Mail::assertQueued(PaymentReviewAlert::class, function (PaymentReviewAlert $mail) use ($paidOrder): bool {
            return $mail->hasTo(self::ADMIN_EMAIL) && $mail->order->is($paidOrder);
        });
        $this->assertQueuedTimes(PaymentReviewAlert::class, 1);
        Mail::assertNotQueued(PaymentConfirmedMail::class);
        Mail::assertNotQueued(AdminPaidOrderAlert::class);
        Mail::assertQueuedCount(1);
    }

    public function test_status_email_templates_render_branded_content_for_each_status(): void
    {
        $urlFor = fn (Order $order): string => "https://vapecircuit.test/orders/{$order->order_number}?signature=abc";

        // Processing.
        $processing = $this->renderableOrder([
            'status' => Order::STATUS_PROCESSING,
            'paid_at' => now(),
        ]);
        $number = $processing->order_number;
        $processingMail = new OrderStatusUpdateMail($processing->fresh('items'), Order::STATUS_PROCESSING, $urlFor($processing), 'Packing now');
        $this->assertSame("Order {$number} is being prepared", $processingMail->envelope()->subject);
        $html = $processingMail->render();
        foreach ([
            'Vape Circuit',
            '#0b1e35',
            "Order {$number} is being prepared.",
            'Processing',
            'We will email you again as soon as your order is dispatched.',
            'Note from our team',
            'Packing now',
            'Nebula Core Pod Kit',
            'Menthol 20mg',
            'VC-NEB-001',
            'KES 5,300',
            '12 Waiyaki Way, Apt 4B, Westlands, Nairobi, Kenya',
            'View your order',
            'signature=abc',
            'stays valid for 30 days',
            config('storefront.contact.email'),
        ] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }

        // Dispatched.
        $dispatched = $this->renderableOrder([
            'status' => Order::STATUS_DISPATCHED,
            'paid_at' => now(),
            'dispatched_at' => now(),
            'courier_name' => 'Glovo Couriers',
            'tracking_reference' => 'GLV-12345',
        ]);
        $number = $dispatched->order_number;
        $dispatchedMail = new OrderStatusUpdateMail($dispatched->fresh('items'), Order::STATUS_DISPATCHED, $urlFor($dispatched));
        $this->assertSame("Order {$number} has been dispatched", $dispatchedMail->envelope()->subject);
        $html = $dispatchedMail->render();
        foreach ([
            "Order {$number} is on its way.",
            'Dispatched',
            'Courier:',
            'Glovo Couriers',
            'Tracking reference:',
            'GLV-12345',
            'Nebula Core Pod Kit',
            'View your order',
        ] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }

        // Delivered.
        $delivered = $this->renderableOrder([
            'status' => Order::STATUS_DELIVERED,
            'paid_at' => now(),
            'dispatched_at' => now()->subHour(),
            'delivered_at' => now(),
            'delivered_to' => 'Wanjiku N.',
        ]);
        $number = $delivered->order_number;
        $deliveredMail = new OrderStatusUpdateMail($delivered->fresh('items'), Order::STATUS_DELIVERED, $urlFor($delivered), 'Thanks for shopping with us');
        $this->assertSame("Order {$number} has been delivered", $deliveredMail->envelope()->subject);
        $html = $deliveredMail->render();
        foreach ([
            "Order {$number} has been delivered.",
            'Delivered',
            'Received by:',
            'Wanjiku N.',
            'Note from our team',
            'Thanks for shopping with us',
            'Nebula Core Pod Kit',
        ] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }

        // Paid (manual status email with no captured payment).
        $paid = $this->renderableOrder([
            'status' => Order::STATUS_PAID,
            'paid_at' => now(),
        ]);
        $number = $paid->order_number;
        $paidMail = new OrderStatusUpdateMail($paid->fresh('items'), Order::STATUS_PAID, $urlFor($paid));
        $this->assertSame("Order {$number} is confirmed and paid", $paidMail->envelope()->subject);
        $html = $paidMail->render();
        foreach ([
            "Order {$number} is confirmed and paid.",
            'Payment confirmed',
            'We are getting your delivery ready. You can track progress from your order page.',
            'Nebula Core Pod Kit',
        ] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }

        // Cancelled with no captured payment and stock restored.
        $cancelledUnpaid = $this->renderableOrder([
            'status' => Order::STATUS_CANCELLED,
            'cancelled_at' => now(),
            'stock_released_at' => now(),
        ]);
        $number = $cancelledUnpaid->order_number;
        $cancelledUnpaidMail = new OrderStatusUpdateMail(
            $cancelledUnpaid->fresh('items'),
            Order::STATUS_CANCELLED,
            $urlFor($cancelledUnpaid),
            'Item went out of stock.',
        );
        $this->assertSame("Order {$number} has been cancelled", $cancelledUnpaidMail->envelope()->subject);
        $html = $cancelledUnpaidMail->render();
        foreach ([
            "Order {$number} has been cancelled.",
            'Order cancelled',
            'Reason:',
            'Item went out of stock.',
            'returned to stock',
            'No payment was captured for this cancelled order.',
            'Nebula Core Pod Kit',
            'View your order',
        ] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringNotContainsString('Delivering to', $html);

        // Cancelled after refundable payment was captured.
        $cancelledPaid = $this->renderableOrder([
            'status' => Order::STATUS_CANCELLED,
            'paid_at' => now(),
            'cancelled_at' => now(),
        ]);
        Payment::query()->create([
            'order_id' => $cancelledPaid->id,
            'provider' => 'fake',
            'reference' => 'PAY-'.$cancelledPaid->order_number.'-CAP01',
            'amount' => 5300,
            'currency' => 'KES',
            'status' => Payment::STATUS_SUCCESSFUL,
            'channel' => 'card',
            'paid_at' => now(),
        ]);
        $cancelledPaidMail = new OrderStatusUpdateMail($cancelledPaid->fresh('items'), Order::STATUS_CANCELLED, $urlFor($cancelledPaid));
        $html = $cancelledPaidMail->render();
        $this->assertStringContainsString('If you have already paid for this order, our team will contact you about your refund.', $html);
        $this->assertStringNotContainsString('No payment was captured for this cancelled order.', $html);
    }

    public function test_status_update_email_uses_the_configured_sender_and_reply_to(): void
    {
        $order = $this->renderableOrder(['status' => Order::STATUS_PROCESSING]);
        $url = $this->signedOrderUrl($order);

        config([
            'mail.reply_to.address' => 'support@vapecircuit.co.ke',
            'mail.reply_to.name' => 'Vape Circuit Support',
        ]);

        $mailer = (new MailManager($this->app))->mailer('array');
        $mailer->sendNow((new OrderStatusUpdateMail($order->fresh('items'), Order::STATUS_PROCESSING, $url))->to('customer@example.com'));

        $messages = $mailer->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);

        $email = $messages[0]->getOriginalMessage();
        $this->assertSame(config('mail.from.address'), $email->getFrom()[0]->getAddress());
        $this->assertSame('support@vapecircuit.co.ke', $email->getReplyTo()[0]->getAddress());
        $this->assertSame('Vape Circuit Support', $email->getReplyTo()[0]->getName());
    }
}
