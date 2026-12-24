@extends('mail.layout')

@section('title', $subjectLine)
@section('eyebrow', 'Message from Vape Circuit')

@section('content')
    <h1 class="vc-email-h1" style="margin:0 0 10px;font-size:26px;line-height:32px;font-weight:800;letter-spacing:-0.02em;color:#0b1e35;">
        {{ $subjectLine }}
    </h1>
    <p style="margin:0 0 18px;font-size:15px;line-height:24px;color:#4a5566;">
        Hi {{ $recipientName !== '' ? $recipientName : 'there' }},
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px;background-color:#f7f9fe;border:1px solid #dbe4f3;border-radius:12px;">
        <tr>
            <td style="padding:18px 20px;font-size:15px;line-height:24px;color:#0b1e35;white-space:pre-line;">{{ $messageBody }}</td>
        </tr>
    </table>

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 8px;">
        <tr>
            <td align="center" bgcolor="#0b66ff" style="border-radius:999px;">
                <a class="vc-btn" href="{{ $storeUrl }}" style="display:inline-block;padding:14px 26px;font-size:14px;font-weight:700;line-height:20px;color:#ffffff;text-decoration:none;border-radius:999px;">
                    Visit Vape Circuit
                </a>
            </td>
        </tr>
    </table>
@endsection

@section('footer')
    <p style="margin:0;">Questions? Just reply to this email or contact us at {{ $contactEmail }}.</p>
@endsection

@section('footer_note', 'You received this email because you ordered from Vape Circuit.')
