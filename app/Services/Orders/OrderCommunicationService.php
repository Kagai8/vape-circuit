<?php

namespace App\Services\Orders;

use App\Mail\OrderReceivedMail;
use App\Mail\Orders\OrderStatusUpdateMail;
use App\Mail\Payments\PaymentConfirmedMail;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

class OrderCommunicationService
{
    public function __construct(private readonly OrderCommunicationLogger $logger) {}

    public function orderUrl(Order $order): string
    {
        return URL::temporarySignedRoute(
            'orders.show',
            now()->addDays(max(1, (int) config('storefront.checkout.guest_link_days', 30))),
            ['order' => $order->order_number],
            absolute: true,
        );
    }

    public function orderReceived(Order $order): string
    {
        $order = $order->fresh('items') ?? $order;
        $url = $this->orderUrl($order);
        $subject = $order->isCod()
            ? "Order {$order->order_number} confirmed — pay on delivery"
            : "Order {$order->order_number} received — pending payment";

        Mail::to($order->customer_email)->queue(new OrderReceivedMail($order, $url));

        $this->logger->emailQueued(
            $order,
            'order_received',
            $subject,
            $order->isCod()
                ? 'Order confirmed. Pay cash on delivery or collection.'
                : 'Order received. Complete payment using the secure link in the email.',
        );

        return $url;
    }

    public function statusUpdate(Order $order, string $status, ?string $note = null): void
    {
        $order = $order->fresh('items') ?? $order;
        $url = $this->orderUrl($order);
        $subject = $this->statusSubject($order, $status);

        Mail::to($order->customer_email)->queue(new OrderStatusUpdateMail($order, $status, $url, $note));

        $this->logger->emailQueued(
            $order,
            'status_update',
            $subject,
            'Status: '.Order::statusLabelFor($status).($note !== null && trim($note) !== '' ? " · Note: {$note}" : ''),
        );
    }

    public function paymentConfirmed(Order $order, Payment $payment): void
    {
        $order = $order->fresh('items') ?? $order;
        $url = $this->orderUrl($order);
        $subject = "Payment received for order {$order->order_number}";

        Mail::to($order->customer_email)->queue(new PaymentConfirmedMail($order, $payment, $url));

        $this->logger->emailQueued(
            $order,
            'payment_confirmed',
            $subject,
            'Payment confirmed via '.($payment->methodLabel() ?? 'gateway').' · '.$payment->reference,
        );
    }

    /**
     * @return array{kind: string, subject: string}
     */
    public function resendReceipt(Order $order): array
    {
        $payment = $order->payments()
            ->whereIn('status', [Payment::STATUS_SUCCESSFUL, Payment::STATUS_PARTIALLY_REFUNDED])
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->first();

        if ($payment !== null && $order->paymentConfirmed()) {
            $this->paymentConfirmed($order, $payment);

            return ['kind' => 'payment_confirmed', 'subject' => "Payment received for order {$order->order_number}"];
        }

        $this->orderReceived($order);

        return [
            'kind' => 'order_received',
            'subject' => $order->isCod()
                ? "Order {$order->order_number} confirmed — pay on delivery"
                : "Order {$order->order_number} received — pending payment",
        ];
    }

    private function statusSubject(Order $order, string $status): string
    {
        $number = $order->order_number;

        return match ($status) {
            Order::STATUS_PAID => "Order {$number} is confirmed and paid",
            Order::STATUS_PROCESSING => "Order {$number} is being prepared",
            Order::STATUS_DISPATCHED => "Order {$number} has been dispatched",
            Order::STATUS_DELIVERED => "Order {$number} has been delivered",
            Order::STATUS_CANCELLED => "Order {$number} has been cancelled",
            default => "Order {$number} update: ".Order::statusLabelFor($status),
        };
    }
}
