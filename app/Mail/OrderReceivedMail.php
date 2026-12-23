<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderReceivedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Order $order,
        public string $confirmationUrl,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->order->isCod()
            ? "Order {$this->order->order_number} confirmed — pay on delivery"
            : "Order {$this->order->order_number} received — pending payment";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.orders.received',
            with: [
                'order' => $this->order->loadMissing('items'),
                'confirmationUrl' => $this->confirmationUrl,
                'linkDays' => max(1, (int) config('storefront.checkout.guest_link_days', 30)),
                'codInstructions' => app(\App\Services\Settings\StoreSettings::class)->codInstructions(),
            ],
        );
    }
}
