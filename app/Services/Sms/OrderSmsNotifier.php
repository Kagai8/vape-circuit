<?php

namespace App\Services\Sms;

use App\Jobs\SendSmsJob;
use App\Models\Order;
use App\Models\SmsMessage;
use App\Models\SmsOptOut;
use App\Services\Settings\StoreSettings;

class OrderSmsNotifier
{
    public function __construct(
        private readonly StoreSettings $settings,
        private readonly SmsService $sms,
    ) {}

    public function placed(Order $order): void
    {
        if (! $this->settings->smsNotificationEnabled('order_placed') || ! $this->sms->isConfigured()) {
            return;
        }

        $this->queue($order, sprintf(
            'Vape Circuit: Order %s received (%s). Complete payment using the link in your email.',
            $order->order_number,
            $this->totalLabel($order),
        ));
    }

    public function paymentConfirmed(Order $order): void
    {
        $this->statusChanged($order, Order::STATUS_PAID);
    }

    public function statusChanged(Order $order, string $status): void
    {
        if (! $this->settings->smsNotificationEnabled('order_status') || ! $this->sms->isConfigured()) {
            return;
        }

        $message = $this->statusMessage($order, $status);

        if ($message !== null) {
            $this->queue($order, $message);
        }
    }

    private function statusMessage(Order $order, string $status): ?string
    {
        $number = $order->order_number;

        return match ($status) {
            Order::STATUS_PAID => "Vape Circuit: Payment confirmed for order {$number} ({$this->totalLabel($order)}). We'll update you when it moves.",
            Order::STATUS_PROCESSING => "Vape Circuit: Order {$number} is being prepared for ".($order->isPickup() ? 'pickup.' : 'delivery.'),
            Order::STATUS_DISPATCHED => $this->dispatchedMessage($order),
            Order::STATUS_DELIVERED => "Vape Circuit: Order {$number} has been delivered. Thank you for shopping with us.",
            Order::STATUS_CANCELLED => "Vape Circuit: Order {$number} has been cancelled. Contact us if you have any questions.",
            Order::STATUS_REFUNDED => "Vape Circuit: Refund processed for order {$number}. Contact us if you need help.",
            Order::STATUS_PAYMENT_REVIEW => "Vape Circuit: Payment for order {$number} is under review. We'll update you shortly.",
            Order::STATUS_EXPIRED => "Vape Circuit: Order {$number} expired because payment wasn't received in time.",
            default => null,
        };
    }

    private function dispatchedMessage(Order $order): string
    {
        $message = "Vape Circuit: Order {$order->order_number} is on the way.";

        if (filled($order->courier_name)) {
            $message .= " Courier: {$order->courier_name}.";
        }

        if (filled($order->tracking_reference)) {
            $message .= " Tracking: {$order->tracking_reference}.";
        }

        return trim($message);
    }

    private function totalLabel(Order $order): string
    {
        return 'KES '.number_format((float) $order->total, 0);
    }

    private function queue(Order $order, string $message): void
    {
        $phone = SmsPhone::normalize($order->customer_phone);

        if ($phone === null || SmsOptOut::query()->where('phone', $phone)->exists()) {
            return;
        }

        SendSmsJob::dispatch(
            phone: $phone,
            message: $message,
            kind: SmsMessage::KIND_TRANSACTIONAL,
            orderId: $order->id,
        );
    }
}
