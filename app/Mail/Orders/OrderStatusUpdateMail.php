<?php

namespace App\Mail\Orders;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderStatusUpdateMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Order $order,
        public string $status,
        public string $orderUrl,
        public ?string $note = null,
    ) {}

    public function envelope(): Envelope
    {
        $orderNumber = $this->order->order_number;

        $subject = match ($this->status) {
            Order::STATUS_PAID => "Order {$orderNumber} is confirmed and paid",
            Order::STATUS_PROCESSING => "Order {$orderNumber} is being prepared",
            Order::STATUS_DISPATCHED => "Order {$orderNumber} has been dispatched",
            Order::STATUS_DELIVERED => "Order {$orderNumber} has been delivered",
            Order::STATUS_CANCELLED => "Order {$orderNumber} has been cancelled",
            default => "Order {$orderNumber} update: ".Order::statusLabelFor($this->status),
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        $order = $this->order->loadMissing('items');

        $hasCapturedPayment = $order->payments()
            ->whereIn('status', [
                Payment::STATUS_SUCCESSFUL,
                Payment::STATUS_PARTIALLY_REFUNDED,
            ])
            ->exists();

        return new Content(
            view: 'mail.orders.status',
            with: [
                'order' => $order,
                'status' => $this->status,
                'statusLabel' => Order::statusLabelFor($this->status),
                'note' => $this->note !== null && trim($this->note) !== '' ? trim($this->note) : null,
                'orderUrl' => $this->orderUrl,
                'linkDays' => max(1, (int) config('storefront.checkout.guest_link_days', 30)),
                'hasCapturedPayment' => $hasCapturedPayment,
            ],
        );
    }
}
