<?php

namespace App\Services\Payments;

use App\Mail\Payments\AdminPaidOrderAlert;
use App\Mail\Payments\PaymentConfirmedMail;
use App\Mail\Payments\PaymentReviewAlert;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Settings\StoreSettings;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

class PaymentNotifier
{
    public function __construct(private readonly StoreSettings $settings) {}

    public function paymentConfirmed(Order $order, Payment $payment): void
    {
        $order->loadMissing('items');

        $orderUrl = URL::temporarySignedRoute(
            'orders.show',
            now()->addDays(max(1, (int) config('storefront.checkout.guest_link_days', 30))),
            ['order' => $order->order_number],
            absolute: true,
        );

        Mail::to($order->customer_email)->queue(new PaymentConfirmedMail($order, $payment, $orderUrl));

        $adminEmail = $this->adminEmail();

        if ($adminEmail !== null) {
            Mail::to($adminEmail)->queue(new AdminPaidOrderAlert($order, $payment));
        }
    }

    public function paymentReview(Order $order, ?Payment $payment, string $reason): void
    {
        $adminEmail = $this->adminEmail();

        if ($adminEmail === null) {
            return;
        }

        Mail::to($adminEmail)->queue(new PaymentReviewAlert($order, $payment, $reason));
    }

    private function adminEmail(): ?string
    {
        $email = trim((string) ($this->settings->contact()['email'] ?? ''));

        return $email !== '' ? $email : null;
    }
}
