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

class AdminPaidOrderAlert extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Order $order,
        public Payment $payment,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Paid order {$this->order->order_number} — ready to fulfil",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.payments.admin-paid',
            with: [
                'order' => $this->order->loadMissing('items'),
                'payment' => $this->payment->loadMissing('order'),
                'adminUrl' => url("/admin/orders/{$this->order->order_number}"),
            ],
        );
    }
}
