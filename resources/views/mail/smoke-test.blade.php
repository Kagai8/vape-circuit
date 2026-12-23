@extends('mail.layout')

@section('title', 'Vape Circuit mail test')
@section('eyebrow', 'Mail check')

@section('content')
    <h1 class="vc-email-h1" style="margin:0 0 12px;font-size:28px;line-height:34px;font-weight:800;letter-spacing:-0.02em;color:#0b1e35;">Mail delivery is working</h1>
    <p style="margin:0 0 18px;font-size:15px;line-height:24px;color:#3a4658;">
        This message confirms that transactional email from Vape Circuit is being delivered correctly.
    </p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-radius:12px;background-color:#f7f9fe;border:1px solid #e5ebf6;">
        <tr>
            <td style="padding:14px 16px;font-size:13px;line-height:22px;color:#3a4658;">
                <strong style="color:#0b1e35;">Store URL:</strong> {{ $appUrl }}<br>
                <strong style="color:#0b1e35;">Queued at:</strong> {{ $sentAt }}
            </td>
        </tr>
    </table>
@endsection

@section('footer', 'Vape Circuit · Nairobi, Kenya')
@section('footer_note', 'You received this email because a mail test was triggered from the Vape Circuit admin.')
