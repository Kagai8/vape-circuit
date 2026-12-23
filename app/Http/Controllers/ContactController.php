<?php

namespace App\Http\Controllers;

use App\Mail\Enquiries\EnquiryAcknowledgementMail;
use App\Mail\Enquiries\EnquiryReceivedAdminAlert;
use App\Models\Enquiry;
use App\Services\Catalogue\CatalogueSeo;
use App\Services\Notifications\AdminAlertRecipients;
use App\Services\Settings\StoreSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    public function __construct(
        private readonly StoreSettings $settings,
        private readonly AdminAlertRecipients $adminRecipients,
    ) {}

    public function show(): Response
    {
        return Inertia::render('Contact', [
            'pickup' => $this->settings->pickup(),
            'seo' => CatalogueSeo::contactPage([
                ['label' => 'Home', 'url' => '/'],
                ['label' => 'Contact', 'url' => '/contact'],
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Honeypot: real visitors never fill this hidden field. Pretend success
        // so bots get no signal, but store nothing and send no email.
        if (trim((string) $request->input('website', '')) !== '') {
            return redirect()->route('contact')->with('success', 'Thanks — your message has been received.');
        }

        $phone = $request->input('phone');

        if (is_string($phone)) {
            $phone = trim($phone);
            $request->merge(['phone' => $phone !== '' ? $phone : null]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
        ]);

        $enquiry = Enquiry::query()->create([
            'name' => trim($validated['name']),
            'email' => mb_strtolower(trim($validated['email'])),
            'phone' => isset($validated['phone']) ? trim((string) $validated['phone']) : null,
            'subject' => trim($validated['subject']),
            'message' => trim($validated['message']),
            'status' => Enquiry::STATUS_NEW,
        ]);

        foreach ($this->adminRecipients->emails() as $adminEmail) {
            Mail::to($adminEmail)->queue(new EnquiryReceivedAdminAlert($enquiry));
        }

        Mail::to($enquiry->email)->queue(new EnquiryAcknowledgementMail($enquiry));

        return redirect()->route('contact')->with(
            'success',
            'Thanks — your message has been received. We will reply within one business day.',
        );
    }
}
