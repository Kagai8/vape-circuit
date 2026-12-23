<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\SmokeTestMail;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class SystemController extends Controller
{
    public function sendTestEmail(Request $request, AuditLogger $audit): RedirectResponse
    {
        $email = $request->user()?->email;

        if (! is_string($email) || trim($email) === '') {
            return back()->with('error', 'Your admin account has no email address to send a test to.');
        }

        $mailer = (string) config('mail.default', 'log');

        Mail::to($email)->queue(new SmokeTestMail);

        $audit->record($request, 'setup.test_email_queued', "Queued test email to {$email} via {$mailer}", null, [
            'mailer' => $mailer,
            'recipient' => $email,
        ]);

        return back()->with('success', "Test email queued to {$email} using the {$mailer} mailer.");
    }
}
