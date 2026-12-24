<?php

namespace App\Mail\Customers;

use App\Services\Settings\StoreSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BulkMessageMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $recipientName,
        public string $subjectLine,
        public string $messageBody,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        $contact = app(StoreSettings::class)->contact();

        return new Content(
            view: 'mail.customers.bulk',
            with: [
                'recipientName' => trim($this->recipientName),
                'subjectLine' => $this->subjectLine,
                'messageBody' => $this->messageBody,
                'contactEmail' => $contact['email'] ?? (string) config('storefront.contact.email'),
                'storeUrl' => url('/'),
            ],
        );
    }
}
