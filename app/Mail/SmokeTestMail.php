<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SmokeTestMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Vape Circuit mail test',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.smoke-test',
            with: [
                'appUrl' => config('app.url'),
                'sentAt' => now()->toIso8601String(),
            ],
        );
    }
}
