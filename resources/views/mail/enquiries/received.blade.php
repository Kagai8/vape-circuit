@extends('mail.layout')

@section('title', 'We received your message')
@section('eyebrow', 'Message received')

@section('content')
    <h1 class="vc-email-h1" style="margin:0 0 10px;font-size:26px;line-height:32px;font-weight:800;letter-spacing:-0.02em;color:#0b1e35;">
        Thanks, {{ $enquiry->name }} — we have your message.
    </h1>
    <p style="margin:0 0 22px;font-size:15px;line-height:24px;color:#4a5566;">
        We received your enquiry about <strong style="color:#0b1e35;">{{ $enquiry->subject }}</strong> and our team will reply as soon as possible, usually within one business day.
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;background-color:#f7f9fe;border:1px solid #dbe4f3;border-radius:12px;">
        <tr>
            <td style="padding:16px 18px;font-size:14px;line-height:22px;color:#0b1e35;">
                <p style="margin:0 0 6px;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#6d737e;">Your message</p>
                <p style="margin:0;white-space:pre-line;color:#4a5566;">{{ $enquiry->message }}</p>
            </td>
        </tr>
    </table>

    <p style="margin:0;font-size:13px;line-height:20px;color:#4a5566;">
        Need to add something? Reply to this email or reach us at {{ $contact['email'] ?: config('storefront.contact.email') }}.
    </p>
@endsection

@section('footer')
    <p style="margin:0;">Questions? Just reply to this email or contact us at {{ $contact['email'] ?: config('storefront.contact.email') }}.</p>
@endsection

@section('footer_note', 'You received this email because you contacted Vape Circuit.')
