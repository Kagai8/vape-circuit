@extends('mail.layout')

@section('title', 'Reset your Vape Circuit password')
@section('eyebrow', 'Account security')

@section('content')
    <h1 class="vc-email-h1" style="margin:0 0 12px;font-size:28px;line-height:34px;font-weight:800;letter-spacing:-0.02em;color:#0b1e35;">Reset your password</h1>
    <p style="margin:0 0 18px;font-size:15px;line-height:24px;color:#3a4658;">
        @if (!empty($name))
            Hi {{ $name }},
        @else
            Hi there,
        @endif
        we received a request to reset the password for <strong style="color:#0b1e35;">{{ $email }}</strong>.
    </p>
    <p style="margin:0 0 24px;">
        <a class="vc-btn" href="{{ $url }}" style="display:inline-block;padding:13px 26px;border-radius:999px;background-color:#0b66ff;color:#ffffff;font-size:14px;font-weight:700;text-decoration:none;">Reset password</a>
    </p>
    <p style="margin:0 0 14px;font-size:13px;line-height:20px;color:#6d737e;">
        This link expires in {{ $expireMinutes }} minutes. If the button does not work, copy and paste this address into your browser:
    </p>
    <p style="margin:0 0 20px;padding:12px 14px;border-radius:12px;background-color:#f7f9fe;border:1px solid #e5ebf6;font-size:12px;line-height:18px;word-break:break-all;">
        <a href="{{ $url }}" style="color:#0b66ff;">{{ $url }}</a>
    </p>
    <p style="margin:0;font-size:14px;line-height:22px;color:#3a4658;">
        If you did not request a password reset, you can safely ignore this email — your password will not change.
    </p>
@endsection

@section('footer', 'Vape Circuit · Nairobi, Kenya')
@section('footer_note', 'You received this email because a password reset was requested for your Vape Circuit account.')
