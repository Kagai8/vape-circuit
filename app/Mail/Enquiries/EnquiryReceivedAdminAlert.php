<?php

namespace App\Mail\Enquiries;

use App\Models\Enquiry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EnquiryReceivedAdminAlert extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Enquiry $enquiry) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "New enquiry from {$this->enquiry->name}: {$this->enquiry->subject}",
            replyTo: [new Address($this->enquiry->email, $this->enquiry->name)],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.enquiries.admin-alert',
            with: [
                'enquiry' => $this->enquiry,
                'adminUrl' => route('admin.enquiries.show', ['enquiry' => $this->enquiry]),
            ],
        );
    }
}
