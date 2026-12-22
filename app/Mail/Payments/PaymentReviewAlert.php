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

class PaymentReviewAlert extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Order $order,
        public ?Payment $payment,
        public string $reason,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "URGENT: Payment review needed — order {$this->order->order_number}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.payments.review',
            with: [
                'order' => $this->order->loadMissing('items'),
                'payment' => $this->payment?->loadMissing('order'),
                'reason' => $this->reason,
                'adminUrl' => url("/admin/orders/{$this->order->order_number}"),
            ],
        );
    }
}
