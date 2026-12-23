<?php

namespace App\Mail\Enquiries;

use App\Models\Enquiry;
use App\Services\Settings\StoreSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EnquiryAcknowledgementMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Enquiry $enquiry) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'We received your message — Vape Circuit',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.enquiries.received',
            with: [
                'enquiry' => $this->enquiry,
                'contact' => app(StoreSettings::class)->contact(),
            ],
        );
    }
}
