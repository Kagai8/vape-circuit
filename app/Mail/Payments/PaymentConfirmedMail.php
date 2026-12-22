<?php

namespace App\Mail\Payments;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PaymentConfirmedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Order $order,
        public Payment $payment,
        public string $orderUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Payment received for order {$this->order->order_number}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.payments.confirmed',
            with: [
                'order' => $this->order->loadMissing('items'),
                'payment' => $this->payment->loadMissing('order'),
                'orderUrl' => $this->orderUrl,
                'linkDays' => max(1, (int) config('storefront.checkout.guest_link_days', 30)),
            ],
        );
    }
}
