<?php

namespace App\Services\Payments;

use App\Mail\Payments\AdminPaidOrderAlert;
use App\Mail\Payments\PaymentReviewAlert;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Notifications\AdminAlertRecipients;
use App\Services\Orders\OrderCommunicationService;
use App\Services\Sms\OrderSmsNotifier;
use Illuminate\Support\Facades\Mail;

class PaymentNotifier
{
    public function __construct(
        private readonly AdminAlertRecipients $recipients,
        private readonly OrderSmsNotifier $orderSms,
        private readonly OrderCommunicationService $communications,
    ) {}

    public function paymentConfirmed(Order $order, Payment $payment): void
    {
        $order->loadMissing('items');

        $this->communications->paymentConfirmed($order, $payment);

        foreach ($this->recipients->emails() as $adminEmail) {
            Mail::to($adminEmail)->queue(new AdminPaidOrderAlert($order, $payment));
        }

        $this->orderSms->paymentConfirmed($order);
    }

    public function paymentReview(Order $order, ?Payment $payment, string $reason): void
    {
        foreach ($this->recipients->emails() as $adminEmail) {
            Mail::to($adminEmail)->queue(new PaymentReviewAlert($order, $payment, $reason));
        }

        $this->orderSms->statusChanged($order, Order::STATUS_PAYMENT_REVIEW);
    }
}
