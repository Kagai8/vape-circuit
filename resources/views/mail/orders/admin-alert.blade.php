@extends('mail.layout')

@section('title', "New order {$order->order_number}")
@section('eyebrow', 'New order alert')

@section('content')
    <h1 class="vc-email-h1" style="margin:0 0 10px;font-size:26px;line-height:32px;font-weight:800;letter-spacing:-0.02em;color:#0b1e35;">
        New order {{ $order->order_number }}
    </h1>
    <p style="margin:0 0 22px;font-size:15px;line-height:24px;color:#4a5566;">
        A new {{ $order->isPickup() ? 'pickup' : 'delivery' }} order was placed on the storefront and is awaiting payment.
        @if ($order->stock_reserved_until)
            Stock is reserved until <strong style="color:#0b1e35;">{{ $order->stock_reserved_until->timezone(config('app.timezone'))->format('j M Y, g:ia') }}</strong>.
        @endif
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;background-color:#f7f9fe;border:1px solid #dbe4f3;border-radius:12px;">
        <tr>
            <td style="padding:16px 18px;font-size:14px;line-height:22px;color:#0b1e35;">
                <p style="margin:0 0 6px;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#6d737e;">Customer</p>
                <p style="margin:0 0 2px;font-weight:700;">{{ $order->customer_name }}</p>
                <p style="margin:0 0 2px;color:#4a5566;">{{ $order->customer_email }} &middot; {{ $order->customer_phone }}</p>
                <p style="margin:8px 0 0;color:#4a5566;"><strong style="color:#0b1e35;">{{ $order->isPickup() ? 'Pickup' : 'Deliver' }}:</strong> {{ $order->delivery_address['formatted'] ?? '' }}</p>
                @if (! empty($order->delivery_address['notes']))
                    <p style="margin:6px 0 0;color:#4a5566;"><strong style="color:#0b1e35;">Notes:</strong> {{ $order->delivery_address['notes'] }}</p>
                @endif
                @if (! $order->isPickup() && ! empty($order->delivery_quote['eta_label']))
                    <p style="margin:6px 0 0;color:#4a5566;">Estimated delivery: <strong style="color:#0b1e35;">{{ $order->delivery_quote['eta_label'] }}</strong></p>
                @endif
            </td>
        </tr>
    </table>

    @include('mail.orders.partials.items', ['order' => $order])

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 8px;">
        <tr>
            <td align="center" bgcolor="#0b1e35" style="border-radius:999px;">
                <a class="vc-btn" href="{{ $adminUrl }}" style="display:inline-block;padding:14px 26px;font-size:14px;font-weight:700;line-height:20px;color:#ffffff;text-decoration:none;border-radius:999px;">
                    Open admin workspace
                </a>
            </td>
        </tr>
    </table>
@endsection

@section('footer')
    <p style="margin:0;">This alert was sent to the store contact email configured in Vape Circuit admin settings.</p>
@endsection
