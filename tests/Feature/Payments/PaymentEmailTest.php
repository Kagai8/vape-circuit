<?php

namespace Tests\Feature\Payments;

use App\Mail\Payments\AdminPaidOrderAlert;
use App\Mail\Payments\PaymentConfirmedMail;
use App\Mail\Payments\PaymentReviewAlert;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\PaymentNotifier;
use App\Services\Settings\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PaymentEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    private function confirmedOrder(): Order
    {
        $order = Order::factory()->create([
            'order_number' => 'VC-261222-PAY001',
            'status' => Order::STATUS_PAID,
            'customer_name' => 'Wanjiku Njoroge',
            'customer_email' => 'wanjiku@example.com',
            'customer_phone' => '+254712345678',
            'subtotal' => 5000,
            'delivery_fee' => 300,
            'total' => 5300,
            'delivery_notes' => 'Call on arrival',
            'paid_at' => now(),
            'stock_confirmed_at' => now(),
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
        ]);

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

    private function successfulPayment(Order $order, array $overrides = []): Payment
    {
        return Payment::query()->create(array_merge([
            'order_id' => $order->id,
            'provider' => 'fake',
            'reference' => 'PAY-VC-261222-PAY001-ABC123',
            'amount' => 5300,
            'currency' => 'KES',
            'status' => Payment::STATUS_SUCCESSFUL,
            'channel' => 'card',
            'provider_transaction_id' => 'FAKE-9001',
            'gateway_response' => 'Successful',
            'paid_at' => now(),
        ], $overrides));
    }

    public function test_customer_payment_confirmation_email_renders_receipt_details_and_signed_link(): void
    {
        $order = $this->confirmedOrder();
        $payment = $this->successfulPayment($order);

        $url = URL::temporarySignedRoute(
            'orders.show',
            now()->addDays(30),
            ['order' => $order->order_number],
            absolute: true,
        );

        $mail = new PaymentConfirmedMail($order->fresh('items'), $payment, $url);

        $this->assertSame(
            'Payment received for order VC-261222-PAY001',
            $mail->envelope()->subject,
        );

        $html = $mail->render();

        $this->assertStringContainsString('Vape Circuit', $html);
        $this->assertStringContainsString('Wanjiku Njoroge', $html);
        $this->assertStringContainsString('Payment received — order VC-261222-PAY001 is confirmed.', $html);
        $this->assertStringContainsString('Reference:', $html);
        $this->assertStringContainsString('PAY-VC-261222-PAY001-ABC123', $html);
        $this->assertStringContainsString('Method:', $html);
        $this->assertStringContainsString('Card', $html);
        $this->assertStringContainsString('Paid:', $html);
        $this->assertStringContainsString('Amount:', $html);
        $this->assertStringContainsString('KES 5,300', $html);
        $this->assertStringContainsString('Nebula Core Pod Kit', $html);
        $this->assertStringContainsString('Menthol 20mg', $html);
        $this->assertStringContainsString('VC-NEB-001', $html);
        $this->assertStringContainsString('Qty 2', $html);
        $this->assertStringContainsString('KES 2,500', $html);
        $this->assertStringContainsString('KES 5,000', $html);
        $this->assertStringContainsString('KES 300', $html);
        $this->assertStringContainsString('Delivering to', $html);
        $this->assertStringContainsString('12 Waiyaki Way, Apt 4B, Westlands, Nairobi, Kenya', $html);
        $this->assertStringContainsString('Call on arrival', $html);
        $this->assertStringContainsString('30–60 min', $html);
        $this->assertStringContainsString('View your order', $html);
        $this->assertStringContainsString('orders/VC-261222-PAY001', $html);
        $this->assertStringContainsString('signature=', $html);
        $this->assertStringContainsString('stays valid for 30 days', $html);
        $this->assertStringContainsString(config('storefront.contact.email'), $html);
    }

    public function test_admin_paid_order_alert_renders_customer_items_and_admin_link(): void
    {
        $order = $this->confirmedOrder();
        $payment = $this->successfulPayment($order);

        $mail = new AdminPaidOrderAlert($order->fresh('items'), $payment);

        $this->assertSame(
            'Paid order VC-261222-PAY001 — ready to fulfil',
            $mail->envelope()->subject,
        );

        $html = $mail->render();

        $this->assertStringContainsString('Order VC-261222-PAY001 has been paid', $html);
        $this->assertStringContainsString('Reference:', $html);
        $this->assertStringContainsString('PAY-VC-261222-PAY001-ABC123', $html);
        $this->assertStringContainsString('Fake &middot; Card', $html);
        $this->assertStringContainsString('Wanjiku Njoroge', $html);
        $this->assertStringContainsString('wanjiku@example.com', $html);
        $this->assertStringContainsString('+254712345678', $html);
        $this->assertStringContainsString('12 Waiyaki Way, Apt 4B, Westlands, Nairobi, Kenya', $html);
        $this->assertStringContainsString('Call on arrival', $html);
        $this->assertStringContainsString('Nebula Core Pod Kit', $html);
        $this->assertStringContainsString('Menthol 20mg', $html);
        $this->assertStringContainsString('VC-NEB-001', $html);
        $this->assertStringContainsString('KES 2,500', $html);
        $this->assertStringContainsString('KES 5,000', $html);
        $this->assertStringContainsString('KES 300', $html);
        $this->assertStringContainsString('KES 5,300', $html);
        $this->assertStringContainsString('Open this order in admin', $html);
        $this->assertStringContainsString('/admin/orders/VC-261222-PAY001', $html);
    }

    public function test_payment_review_email_renders_reason_attempt_details_and_admin_link(): void
    {
        $order = $this->confirmedOrder();
        $order->update(['status' => Order::STATUS_PAYMENT_REVIEW, 'paid_at' => null, 'stock_confirmed_at' => null]);

        $payment = $this->successfulPayment($order, [
            'provider' => 'paystack',
            'status' => Payment::STATUS_NEEDS_REVIEW,
            'reference' => 'PAY-REVIEW-0001',
            'amount' => 5000,
            'provider_transaction_id' => 'PS-TXN-777',
            'gateway_response' => 'Successful',
            'review_reason' => 'Amount mismatch: gateway reported KES 5,000 but order total is KES 5,300.',
        ]);

        $mail = new PaymentReviewAlert(
            $order->fresh('items'),
            $payment,
            (string) $payment->review_reason,
        );

        $this->assertSame(
            'URGENT: Payment review needed — order VC-261222-PAY001',
            $mail->envelope()->subject,
        );

        $html = $mail->render();

        $this->assertStringContainsString('Payment review needed for VC-261222-PAY001', $html);
        $this->assertStringContainsString('Payment under review', $html);
        $this->assertStringContainsString('Why this was flagged', $html);
        $this->assertStringContainsString('Amount mismatch: gateway reported KES 5,000 but order total is KES 5,300.', $html);
        $this->assertStringContainsString('Payment attempt', $html);
        $this->assertStringContainsString('Reference:', $html);
        $this->assertStringContainsString('PAY-REVIEW-0001', $html);
        $this->assertStringContainsString('Paystack &middot; Card', $html);
        $this->assertStringContainsString('Payment status:', $html);
        $this->assertStringContainsString('Needs review', $html);
        $this->assertStringContainsString('Amount on payment:', $html);
        $this->assertStringContainsString('KES 5,000', $html);
        $this->assertStringContainsString('Order total:', $html);
        $this->assertStringContainsString('KES 5,300', $html);
        $this->assertStringContainsString('Gateway response:', $html);
        $this->assertStringContainsString('Successful', $html);
        $this->assertStringContainsString('Provider transaction:', $html);
        $this->assertStringContainsString('PS-TXN-777', $html);
        $this->assertStringContainsString('Wanjiku Njoroge', $html);
        $this->assertStringContainsString('12 Waiyaki Way, Apt 4B, Westlands, Nairobi, Kenya', $html);
        $this->assertStringContainsString('Nebula Core Pod Kit', $html);
        $this->assertStringContainsString('Menthol 20mg', $html);
        $this->assertStringContainsString('VC-NEB-001', $html);
        $this->assertStringContainsString('Review this order', $html);
        $this->assertStringContainsString('/admin/orders/VC-261222-PAY001', $html);
    }

    public function test_payment_review_email_without_a_stored_payment_explains_fallback(): void
    {
        $order = $this->confirmedOrder();
        $order->update(['status' => Order::STATUS_PAYMENT_REVIEW]);

        $html = (new PaymentReviewAlert(
            $order->fresh('items'),
            null,
            'Reference mismatch: received payment for an unknown reference.',
        ))->render();

        $this->assertStringContainsString('Payment review needed for VC-261222-PAY001', $html);
        $this->assertStringContainsString('Reference mismatch: received payment for an unknown reference.', $html);
        $this->assertStringContainsString('No stored payment attempt matches this event yet.', $html);
        $this->assertStringContainsString('VC-261222-PAY001', $html);
        $this->assertStringContainsString('Nebula Core Pod Kit', $html);
    }

    public function test_payment_emails_use_configured_sender_and_reply_to(): void
    {
        $order = $this->confirmedOrder();
        $payment = $this->successfulPayment($order);
        $url = 'https://example.test/orders/VC-261222-PAY001';

        config([
            'mail.reply_to.address' => 'support@vapecircuit.co.ke',
            'mail.reply_to.name' => 'Vape Circuit Support',
        ]);

        $mailer = (new MailManager($this->app))->mailer('array');
        $mailer->sendNow((new PaymentConfirmedMail($order, $payment, $url))->to('customer@example.com'));
        $mailer->sendNow((new AdminPaidOrderAlert($order, $payment))->to('orders@example.com'));
        $mailer->sendNow((new PaymentReviewAlert($order, $payment, 'Check this payment.'))->to('orders@example.com'));

        $messages = $mailer->getSymfonyTransport()->messages();
        $this->assertCount(3, $messages);

        foreach ($messages as $sent) {
            $email = $sent->getOriginalMessage();

            $this->assertSame(config('mail.from.address'), $email->getFrom()[0]->getAddress());
            $this->assertCount(1, $email->getReplyTo());
            $this->assertSame('support@vapecircuit.co.ke', $email->getReplyTo()[0]->getAddress());
            $this->assertSame('Vape Circuit Support', $email->getReplyTo()[0]->getName());
        }
    }

    public function test_payment_notifier_queues_to_the_customer_and_configured_contact_email(): void
    {
        app(StoreSettings::class)->set('contact.email', 'payments@vapecircuit.co.ke');

        $order = $this->confirmedOrder();
        $payment = $this->successfulPayment($order);

        app(PaymentNotifier::class)->paymentConfirmed($order, $payment);

        Mail::assertQueued(PaymentConfirmedMail::class, function (PaymentConfirmedMail $mail) use ($order): bool {
            return $mail->hasTo('wanjiku@example.com')
                && $mail->order->is($order)
                && str_contains($mail->orderUrl, 'orders/VC-261222-PAY001')
                && str_contains($mail->orderUrl, 'signature=');
        });

        Mail::assertQueued(AdminPaidOrderAlert::class, function (AdminPaidOrderAlert $mail) use ($order): bool {
            return $mail->hasTo('payments@vapecircuit.co.ke')
                && $mail->order->is($order);
        });

        Mail::assertNotQueued(PaymentReviewAlert::class);
        Mail::assertQueuedCount(2);

        Mail::fake();

        app(PaymentNotifier::class)->paymentReview($order, $payment, 'Amount mismatch.');

        Mail::assertQueued(PaymentReviewAlert::class, function (PaymentReviewAlert $mail) use ($order): bool {
            return $mail->hasTo('payments@vapecircuit.co.ke')
                && $mail->order->is($order)
                && $mail->reason === 'Amount mismatch.';
        });

        Mail::assertNotQueued(PaymentConfirmedMail::class);
        Mail::assertNotQueued(AdminPaidOrderAlert::class);
        Mail::assertQueuedCount(1);
    }

    public function test_payment_alerts_fan_out_to_contact_and_administrators_without_duplicates(): void
    {
        app(StoreSettings::class)->set('contact.email', 'payments@vapecircuit.co.ke');
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('staff', 'web');

        $contactAdmin = User::factory()->create(['email' => 'Payments@VapeCircuit.co.ke']);
        $contactAdmin->assignRole('admin');

        $opsAdmin = User::factory()->create(['email' => 'ops@vapecircuit.co.ke']);
        $opsAdmin->assignRole('admin');

        $staff = User::factory()->create(['email' => 'packer@vapecircuit.co.ke']);
        $staff->assignRole('staff');

        $order = $this->confirmedOrder();
        $payment = $this->successfulPayment($order);
        $notifier = app(PaymentNotifier::class);

        $notifier->paymentConfirmed($order, $payment);

        $paidRecipients = Mail::queued(AdminPaidOrderAlert::class)
            ->flatMap(fn (AdminPaidOrderAlert $mail): array => array_column($mail->to, 'address'))
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['ops@vapecircuit.co.ke', 'payments@vapecircuit.co.ke'], $paidRecipients);
        $this->assertNotContains($staff->email, $paidRecipients);
        $this->assertCount(1, Mail::queued(PaymentConfirmedMail::class));
        Mail::assertQueuedCount(3);

        Mail::fake();

        $notifier->paymentReview($order, $payment, 'Amount mismatch.');

        $reviewRecipients = Mail::queued(PaymentReviewAlert::class)
            ->flatMap(fn (PaymentReviewAlert $mail): array => array_column($mail->to, 'address'))
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['ops@vapecircuit.co.ke', 'payments@vapecircuit.co.ke'], $reviewRecipients);
        Mail::assertNotQueued(AdminPaidOrderAlert::class);
        Mail::assertNotQueued(PaymentConfirmedMail::class);
        Mail::assertQueuedCount(2);
    }
}
