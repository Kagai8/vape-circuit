<?php

namespace App\Mail\Enquiries;

use App\Models\Enquiry;
use App\Models\EnquiryReply;
use App\Services\Settings\StoreSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EnquiryReplyMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Enquiry $enquiry,
        public EnquiryReply $reply,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->reply->subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.enquiries.reply',
            with: [
                'enquiry' => $this->enquiry,
                'reply' => $this->reply,
                'contact' => app(StoreSettings::class)->contact(),
            ],
        );
    }
}
