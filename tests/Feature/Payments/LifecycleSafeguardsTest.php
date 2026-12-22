<?php

namespace Tests\Feature\Payments;

use App\Mail\Payments\AdminPaidOrderAlert;
use App\Mail\Payments\PaymentConfirmedMail;
use App\Mail\Payments\PaymentReviewAlert;
use App\Models\Order;
use App\Models\Payment;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;
use Tests\Support\InteractsWithPayments;
use Tests\TestCase;

class LifecycleSafeguardsTest extends TestCase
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

    private function startPaystackPayment(Order $order): Payment
    {
        Http::fake([
            '*/transaction/initialize' => Http::response([
                'status' => true,
                'message' => 'Authorization URL created',
                'data' => [
                    'authorization_url' => 'https://checkout.paystack.com/vc-test-session',
                    'access_code' => 'vc_test_access_code',
                    'reference' => $order->order_number,
                ],
            ]),
        ]);

        $payUrl = URL::temporarySignedRoute(
            'orders.pay',
            now()->addDays(30),
            ['order' => $order->order_number],
        );

        $this->post($payUrl)->assertRedirect('https://checkout.paystack.com/vc-test-session');

        return Payment::query()->latest('id')->firstOrFail();
    }

    private function webhookFor(Payment $payment, array $overrides = []): array
    {
        $payment->loadMissing('order');

        return $this->paystackWebhookPayload([
            'data' => array_merge([
                'reference' => $payment->reference,
                'amount' => Payment::toMinorUnits($payment->amount),
                'currency' => 'KES',
                'metadata' => ['order_number' => $payment->order->order_number],
            ], $overrides),
        ]);
    }

    public function test_late_successful_payment_after_scheduler_expiry_re_reserves_stock_and_confirms_order(): void
    {
        $this->configurePaystack();

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);
        $payment = $this->startPaystackPayment($order);

        $this->assertSame(3, $variant->fresh()->stock);

        $this->travel(2)->hours();
        $this->artisan('orders:release-expired')->assertSuccessful();

        $order->refresh();
        $this->assertSame(Order::STATUS_EXPIRED, $order->status);
        $this->assertNotNull($order->stock_released_at);
        $this->assertSame(5, $variant->fresh()->stock);

        $this->sendPaystackWebhook($this->webhookFor($payment))
            ->assertOk()
            ->assertJson(['status' => 'processed', 'outcome' => 'paid_late']);

        $order->refresh();
        $payment->refresh();

        $this->assertSame(Order::STATUS_PAID, $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertNotNull($order->stock_confirmed_at);
        $this->assertNull($order->stock_released_at);
        $this->assertSame(3, $variant->fresh()->stock);
        $this->assertSame(Payment::STATUS_SUCCESSFUL, $payment->status);

        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'from_status' => Order::STATUS_EXPIRED,
            'to_status' => Order::STATUS_PAID,
            'reason' => 'late_payment_reserved',
            'source' => 'webhook',
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'product_variant_id' => $variant->id,
            'quantity' => 2,
            'reason' => 'order_expired',
            'note' => "Reservation released for {$order->order_number}",
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_variant_id' => $variant->id,
            'quantity' => -2,
            'reason' => 'order_late_payment',
            'note' => "Late payment for {$order->order_number}",
        ]);

        Mail::assertQueued(PaymentConfirmedMail::class, 1);
        Mail::assertQueued(AdminPaidOrderAlert::class, 1);
        Mail::assertNotQueued(PaymentReviewAlert::class);
    }

    public function test_late_payment_without_stock_moves_order_to_review_and_alerts_admin(): void
    {
        $this->configurePaystack();

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);
        $payment = $this->startPaystackPayment($order);

        $this->travel(2)->hours();
        $this->artisan('orders:release-expired')->assertSuccessful();
        $this->assertSame(5, $variant->fresh()->stock);

        // Someone else bought the remaining units before the late payment arrived.
        $variant->forceFill(['stock' => 1])->save();

        $this->sendPaystackWebhook($this->webhookFor($payment))
            ->assertOk()
            ->assertJson(['status' => 'flagged', 'outcome' => 'review']);

        $order->refresh();
        $payment->refresh();

        $this->assertSame(Order::STATUS_PAYMENT_REVIEW, $order->status);
        $this->assertNull($order->paid_at);
        $this->assertNull($order->stock_confirmed_at);
        $this->assertSame(1, $variant->fresh()->stock);
        $this->assertSame(0, StockMovement::query()->where('reason', 'order_late_payment')->count());
        $this->assertSame(Payment::STATUS_SUCCESSFUL, $payment->status);
        $this->assertStringContainsString('stock is no longer available', (string) $payment->review_reason);

        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'from_status' => Order::STATUS_EXPIRED,
            'to_status' => Order::STATUS_PAYMENT_REVIEW,
            'reason' => 'late_payment_stock_unavailable',
            'source' => 'webhook',
        ]);

        Mail::assertQueued(PaymentReviewAlert::class, 1);
        Mail::assertNotQueued(PaymentConfirmedMail::class);
        Mail::assertNotQueued(AdminPaidOrderAlert::class);
    }

    public function test_successful_payment_arriving_after_lapse_before_scheduler_runs_is_treated_as_late(): void
    {
        $this->configurePaystack();

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);
        $payment = $this->startPaystackPayment($order);

        $this->travel(2)->hours();

        // Scheduler has not run yet; settlement must not confirm a lapsed reservation.
        $this->sendPaystackWebhook($this->webhookFor($payment))
            ->assertOk()
            ->assertJson(['status' => 'processed', 'outcome' => 'paid_late']);

        $order->refresh();
        $payment->refresh();

        $this->assertSame(Order::STATUS_PAID, $order->status);
        $this->assertNull($order->stock_released_at);
        $this->assertSame(3, $variant->fresh()->stock);
        $this->assertSame(Payment::STATUS_SUCCESSFUL, $payment->status);

        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'from_status' => Order::STATUS_PENDING_PAYMENT,
            'to_status' => Order::STATUS_EXPIRED,
            'reason' => 'reservation_expired',
        ]);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'from_status' => Order::STATUS_EXPIRED,
            'to_status' => Order::STATUS_PAID,
            'reason' => 'late_payment_reserved',
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_variant_id' => $variant->id,
            'quantity' => -2,
            'reason' => 'order_late_payment',
        ]);

        Mail::assertQueued(PaymentConfirmedMail::class, 1);
        Mail::assertQueued(AdminPaidOrderAlert::class, 1);
    }

    public function test_extra_payment_on_an_already_paid_order_is_flagged_without_changing_the_order(): void
    {
        $this->configurePaystack();

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);
        $payment = $this->startPaystackPayment($order);

        $this->sendPaystackWebhook($this->webhookFor($payment))->assertOk();
        $order->refresh();
        $paidAt = $order->paid_at?->toIso8601String();
        $this->assertSame(Order::STATUS_PAID, $order->status);

        $extra = Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'paystack',
            'reference' => 'PAY-'.$order->order_number.'-DUP001',
            'amount' => $order->total,
            'currency' => 'KES',
            'status' => Payment::STATUS_PENDING,
        ]);

        $this->sendPaystackWebhook($this->webhookFor($extra, ['id' => 900101]))
            ->assertOk()
            ->assertJson(['status' => 'flagged', 'outcome' => 'review']);

        $order->refresh();
        $extra->refresh();

        $this->assertSame(Order::STATUS_PAID, $order->status);
        $this->assertSame($paidAt, $order->paid_at?->toIso8601String());
        $this->assertSame(3, $variant->fresh()->stock);
        $this->assertSame(Payment::STATUS_NEEDS_REVIEW, $extra->status);
        $this->assertStringContainsString('already Paid', (string) $extra->review_reason);
        $this->assertStringContainsString('extra payment was captured but not applied', (string) $extra->review_reason);
        $this->assertSame(Payment::STATUS_SUCCESSFUL, $payment->fresh()->status);

        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'from_status' => Order::STATUS_PAID,
            'to_status' => Order::STATUS_PAID,
            'reason' => 'double_payment_detected',
            'source' => 'webhook',
        ]);

        Mail::assertQueued(PaymentConfirmedMail::class, 1);
        Mail::assertQueued(AdminPaidOrderAlert::class, 1);
        Mail::assertQueued(PaymentReviewAlert::class, 1);
    }

    public function test_admin_can_cancel_an_unpaid_order_and_restore_reserved_stock(): void
    {
        $admin = $this->admin();
        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);

        $this->assertSame(3, $variant->fresh()->stock);

        $response = $this->actingAs($admin)->post(route('admin.orders.cancel', [
            'order' => $order->order_number,
        ]), ['note' => 'Customer asked to cancel']);

        $response->assertRedirect(route('admin.orders.show', ['order' => $order->order_number]));
        $response->assertSessionHas('success', function (string $message) use ($order): bool {
            return str_contains($message, "Order {$order->order_number} cancelled (was Awaiting payment).")
                && str_contains($message, 'Any reserved stock was restored.');
        });

        $order->refresh();

        $this->assertSame(Order::STATUS_CANCELLED, $order->status);
        $this->assertNotNull($order->cancelled_at);
        $this->assertNotNull($order->stock_released_at);
        $this->assertSame(5, $variant->fresh()->stock);

        $this->assertDatabaseHas('stock_movements', [
            'product_variant_id' => $variant->id,
            'user_id' => $admin->id,
            'quantity' => 2,
            'reason' => 'order_cancelled',
            'note' => "Cancelled order {$order->order_number}",
        ]);

        $history = $order->statusHistory()->where('reason', 'manual_cancel')->firstOrFail();

        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $history->from_status);
        $this->assertSame(Order::STATUS_CANCELLED, $history->to_status);
        $this->assertSame('admin', $history->source);
        $this->assertSame($admin->id, $history->user_id);
        $this->assertStringContainsString('Customer asked to cancel', (string) $history->note);
        $this->assertStringContainsString('Reserved stock restored (2 unit(s)).', (string) $history->note);

        $this->from(route('admin.orders.show', ['order' => $order->order_number]))
            ->post(route('admin.orders.cancel', ['order' => $order->order_number]))
            ->assertRedirect(route('admin.orders.show', ['order' => $order->order_number]))
            ->assertSessionHas('error', function (string $message): bool {
                return str_contains($message, 'cannot be cancelled while it is Cancelled');
            });

        $this->assertSame(5, $variant->fresh()->stock);
        $this->assertSame(2, StockMovement::query()->where('product_variant_id', $variant->id)->count());
    }

    public function test_admin_cancel_works_from_payment_review_and_paid_orders_with_restock_policy(): void
    {
        $this->configurePaystack();
        $admin = $this->admin();

        $variant = $this->makeVariant(['stock' => 5]);
        $reviewOrder = $this->placeOrder($variant, 2);
        $reviewPayment = $this->startPaystackPayment($reviewOrder);

        $this->sendPaystackWebhook($this->webhookFor($reviewPayment, ['amount' => 500000]))->assertOk();
        $this->assertSame(Order::STATUS_PAYMENT_REVIEW, $reviewOrder->fresh()->status);
        $this->assertSame(3, $variant->fresh()->stock);

        $this->actingAs($admin)
            ->post(route('admin.orders.cancel', ['order' => $reviewOrder->order_number]), ['note' => 'Fake payment attempt'])
            ->assertRedirect(route('admin.orders.show', ['order' => $reviewOrder->order_number]))
            ->assertSessionHas('success');

        $reviewOrder->refresh();
        $this->assertSame(Order::STATUS_CANCELLED, $reviewOrder->status);
        $this->assertNotNull($reviewOrder->stock_released_at);
        $this->assertSame(5, $variant->fresh()->stock);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $reviewOrder->id,
            'from_status' => Order::STATUS_PAYMENT_REVIEW,
            'to_status' => Order::STATUS_CANCELLED,
            'reason' => 'manual_cancel',
        ]);

        $paidOrder = $this->placeOrder($variant, 1);
        $paidPayment = $this->startPaystackPayment($paidOrder);
        $this->sendPaystackWebhook($this->webhookFor($paidPayment))->assertOk();
        $this->assertSame(Order::STATUS_PAID, $paidOrder->fresh()->status);
        $this->assertSame(4, $variant->fresh()->stock);

        $this->actingAs($admin)
            ->post(route('admin.orders.cancel', ['order' => $paidOrder->order_number]), [
                'note' => 'Customer changed their mind',
                'restock' => false,
            ])
            ->assertRedirect(route('admin.orders.show', ['order' => $paidOrder->order_number]))
            ->assertSessionHas('success', function (string $message) use ($paidOrder): bool {
                return str_contains($message, "Order {$paidOrder->order_number} cancelled (was Paid).")
                    && str_contains($message, 'Stock was not restocked.')
                    && str_contains($message, 'Record the refund once the money has been returned.');
            });

        $paidOrder->refresh();
        $this->assertSame(Order::STATUS_CANCELLED, $paidOrder->status);
        $this->assertNotNull($paidOrder->cancelled_at);
        $this->assertNull($paidOrder->stock_released_at);
        $this->assertSame(4, $variant->fresh()->stock);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $paidOrder->id,
            'from_status' => Order::STATUS_PAID,
            'to_status' => Order::STATUS_CANCELLED,
            'reason' => 'manual_cancel',
        ]);

        // Captured payments stay refundable after cancellation.
        $this->actingAs($admin)
            ->get(route('admin.orders.show', ['order' => $paidOrder->order_number]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('actions.can_refund', true)
                ->where('actions.refundable_amount', 2800)
                ->where('actions.has_captured_payment', true));
    }

    public function test_admin_can_manually_move_a_review_order_to_paid_and_invalid_targets_are_rejected(): void
    {
        $this->configurePaystack();
        $admin = $this->admin();

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);
        $payment = $this->startPaystackPayment($order);

        $this->sendPaystackWebhook($this->webhookFor($payment, ['amount' => 500000]))->assertOk();
        $this->assertSame(Order::STATUS_PAYMENT_REVIEW, $order->fresh()->status);

        $response = $this->actingAs($admin)->patch(route('admin.orders.status', [
            'order' => $order->order_number,
        ]), [
            'status' => 'paid',
            'note' => 'Matched manual bank statement',
        ]);

        $response->assertRedirect(route('admin.orders.show', ['order' => $order->order_number]));
        $response->assertSessionHas('success', "Order {$order->order_number} moved from Payment under review to Paid.");

        $order->refresh();

        $this->assertSame(Order::STATUS_PAID, $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertNotNull($order->stock_confirmed_at);
        $this->assertSame(3, $variant->fresh()->stock);

        $history = $order->statusHistory()->where('reason', 'manual_status_update')->firstOrFail();

        $this->assertSame(Order::STATUS_PAYMENT_REVIEW, $history->from_status);
        $this->assertSame(Order::STATUS_PAID, $history->to_status);
        $this->assertSame('admin', $history->source);
        $this->assertSame($admin->id, $history->user_id);
        $this->assertSame('Matched manual bank statement', $history->note);

        $this->actingAs($admin)
            ->from(route('admin.orders.show', ['order' => $order->order_number]))
            ->patch(route('admin.orders.status', ['order' => $order->order_number]), [
                'status' => 'pending_payment',
            ])
            ->assertRedirect(route('admin.orders.show', ['order' => $order->order_number]))
            ->assertSessionHas('error', "Order {$order->order_number} cannot be manually moved from Paid to Awaiting payment.");

        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);

        $this->actingAs($admin)
            ->patch(route('admin.orders.status', ['order' => $order->order_number]), [
                'status' => 'refunded',
            ])
            ->assertSessionHas('error');

        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);
    }

    public function test_admin_can_cancel_via_status_update_and_stock_is_restored(): void
    {
        $admin = $this->admin();
        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);

        $this->actingAs($admin)
            ->patch(route('admin.orders.status', ['order' => $order->order_number]), [
                'status' => 'cancelled',
                'note' => 'Duplicate order',
            ])
            ->assertRedirect(route('admin.orders.show', ['order' => $order->order_number]))
            ->assertSessionHas('success');

        $order->refresh();

        $this->assertSame(Order::STATUS_CANCELLED, $order->status);
        $this->assertSame(5, $variant->fresh()->stock);
        $this->assertNotNull($order->stock_released_at);
    }

    public function test_full_refund_marks_payment_and_order_refunded_with_history(): void
    {
        $this->configurePaystack();
        $admin = $this->admin();

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);
        $payment = $this->startPaystackPayment($order);
        $this->sendPaystackWebhook($this->webhookFor($payment))->assertOk();

        $response = $this->actingAs($admin)->post(route('admin.orders.refund', [
            'order' => $order->order_number,
        ]), [
            'amount' => 5300,
            'reference' => 'RF-0001',
            'note' => 'Returned unopened',
        ]);

        $response->assertRedirect(route('admin.orders.show', ['order' => $order->order_number]));
        $response->assertSessionHas('success', "Refund of KES 5,300 recorded for order {$order->order_number} (ref RF-0001 · payment {$payment->reference}).");

        $order->refresh();
        $payment->refresh();

        $this->assertSame(Order::STATUS_REFUNDED, $order->status);
        $this->assertNotNull($order->refunded_at);
        $this->assertSame(Payment::STATUS_REFUNDED, $payment->status);
        $this->assertSame('5300.00', $payment->refunded_amount);
        $this->assertSame('RF-0001', $payment->refund_reference);
        $this->assertSame('Returned unopened', $payment->refund_note);
        $this->assertSame($admin->id, $payment->refunded_by_id);
        $this->assertNotNull($payment->refunded_at);
        $this->assertSame(0.0, $payment->refundableAmount());

        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'from_status' => Order::STATUS_PAID,
            'to_status' => Order::STATUS_REFUNDED,
            'reason' => 'refund_recorded',
            'source' => 'admin',
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->from(route('admin.orders.show', ['order' => $order->order_number]))
            ->post(route('admin.orders.refund', ['order' => $order->order_number]), [
                'amount' => 100,
                'reference' => 'RF-0002',
            ])
            ->assertRedirect(route('admin.orders.show', ['order' => $order->order_number]))
            ->assertSessionHas('error', "Order {$order->order_number} has already been fully refunded.");

        $this->assertSame('5300.00', $payment->fresh()->refunded_amount);
    }

    public function test_partial_refunds_accumulate_and_over_refunds_are_rejected(): void
    {
        $this->configurePaystack();
        $admin = $this->admin();

        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);
        $payment = $this->startPaystackPayment($order);
        $this->sendPaystackWebhook($this->webhookFor($payment))->assertOk();

        $this->actingAs($admin)
            ->post(route('admin.orders.refund', ['order' => $order->order_number]), [
                'amount' => 2000,
                'reference' => 'RF-1001',
                'note' => 'Partial goodwill refund',
            ])
            ->assertSessionHas('success');

        $payment->refresh();
        $order->refresh();

        $this->assertSame(Payment::STATUS_PARTIALLY_REFUNDED, $payment->status);
        $this->assertSame('2000.00', $payment->refunded_amount);
        $this->assertSame(3300.0, $payment->refundableAmount());
        $this->assertSame(Order::STATUS_PAID, $order->status);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'from_status' => Order::STATUS_PAID,
            'to_status' => Order::STATUS_PAID,
            'reason' => 'partial_refund_recorded',
            'source' => 'admin',
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->from(route('admin.orders.show', ['order' => $order->order_number]))
            ->post(route('admin.orders.refund', ['order' => $order->order_number]), [
                'amount' => 6000,
                'reference' => 'RF-1002',
            ])
            ->assertRedirect(route('admin.orders.show', ['order' => $order->order_number]))
            ->assertSessionHas('error', 'Refund amount cannot exceed the refundable balance of KES 3,300.');

        $this->actingAs($admin)
            ->post(route('admin.orders.refund', ['order' => $order->order_number]), [
                'amount' => 500,
                'reference' => '',
            ])
            ->assertSessionHasErrors('reference');

        $payment->refresh();
        $this->assertSame(Payment::STATUS_PARTIALLY_REFUNDED, $payment->status);
        $this->assertSame('2000.00', $payment->refunded_amount);
        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);

        $this->actingAs($admin)
            ->post(route('admin.orders.refund', ['order' => $order->order_number]), [
                'amount' => 3300,
                'reference' => 'RF-1003',
            ])
            ->assertSessionHas('success');

        $payment->refresh();
        $order->refresh();

        $this->assertSame(Payment::STATUS_REFUNDED, $payment->status);
        $this->assertSame('5300.00', $payment->refunded_amount);
        $this->assertSame('RF-1003', $payment->refund_reference);
        $this->assertSame(Order::STATUS_REFUNDED, $order->status);
        $this->assertNotNull($order->refunded_at);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'from_status' => Order::STATUS_PAID,
            'to_status' => Order::STATUS_REFUNDED,
            'reason' => 'refund_recorded',
        ]);
    }

    public function test_refund_without_a_captured_payment_is_rejected(): void
    {
        $admin = $this->admin();
        $variant = $this->makeVariant(['stock' => 5]);
        $order = $this->placeOrder($variant, 2);

        $this->actingAs($admin)
            ->from(route('admin.orders.show', ['order' => $order->order_number]))
            ->post(route('admin.orders.refund', ['order' => $order->order_number]), [
                'amount' => 1000,
                'reference' => 'RF-2001',
            ])
            ->assertRedirect(route('admin.orders.show', ['order' => $order->order_number]))
            ->assertSessionHas('error', "Order {$order->order_number} has no captured payment to refund.");

        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
        $this->assertSame(0, $order->payments()->count());
    }
}
