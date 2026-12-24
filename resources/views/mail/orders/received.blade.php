@extends('mail.layout')

@php($isCod = $order->isCod())
@section('title', $isCod ? "Order {$order->order_number} confirmed" : "Order {$order->order_number} received")
@section('eyebrow', $isCod ? 'Order confirmed' : 'Order received')

@section('content')
    <h1 class="vc-email-h1" style="margin:0 0 10px;font-size:26px;line-height:32px;font-weight:800;letter-spacing:-0.02em;color:#0b1e35;">
        Thanks, {{ $order->customer_name }} — we have your order.
    </h1>
    <p style="margin:0 0 22px;font-size:15px;line-height:24px;color:#4a5566;">
        @if ($isCod)
            Order <strong style="color:#0b1e35;">{{ $order->order_number }}</strong> is confirmed and we are preparing it.
            You chose to pay cash on {{ $order->isPickup() ? 'collection' : 'delivery' }}.
        @else
            Order <strong style="color:#0b1e35;">{{ $order->order_number }}</strong> is received and awaiting payment.
            We have reserved your items — complete your payment using the secure link below.
        @endif
    </p>

    @include('mail.orders.partials.items', ['order' => $order])

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;background-color:#f7f9fe;border:1px solid #dbe4f3;border-radius:12px;">
        <tr>
            <td style="padding:16px 18px;font-size:14px;line-height:22px;color:#0b1e35;">
                @if ($order->isPickup())
                    @php($pickup = $order->delivery_quote['pickup'] ?? ($order->delivery_address['store'] ?? []))
                    <p style="margin:0 0 6px;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#6d737e;">Pickup at</p>
                    <p style="margin:0 0 2px;font-weight:700;">{{ $pickup['name'] ?? 'Vape Circuit' }}</p>
                    <p style="margin:0 0 2px;">{{ $order->delivery_address['formatted'] ?? implode(', ', array_filter([$pickup['building'] ?? '', $pickup['address'] ?? '', $pickup['area'] ?? '', $pickup['city'] ?? ''])) }}</p>
                    @if (! empty($pickup['phone']))
                        <p style="margin:0 0 2px;color:#4a5566;">{{ $pickup['phone'] }}</p>
                    @endif
                    <p style="margin:0 0 2px;color:#4a5566;">{{ $order->customer_phone }} &middot; {{ $order->customer_email }}</p>
                    <p style="margin:8px 0 0;color:#4a5566;">Collection: <strong style="color:#0b1e35;">{{ $order->delivery_quote['eta_label'] ?? 'Ready for collection' }}</strong> — we will let you know when it is ready.</p>
                @else
                    <p style="margin:0 0 6px;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#6d737e;">Delivering to</p>
                    <p style="margin:0 0 2px;font-weight:700;">{{ $order->delivery_address['name'] ?? $order->customer_name }}</p>
                    <p style="margin:0 0 2px;">{{ $order->delivery_address['formatted'] ?? '' }}</p>
                    <p style="margin:0 0 2px;color:#4a5566;">{{ $order->customer_phone }} &middot; {{ $order->customer_email }}</p>
                @endif
                @if (! empty($order->delivery_address['notes']))
                    <p style="margin:6px 0 0;color:#4a5566;"><strong style="color:#0b1e35;">Notes:</strong> {{ $order->delivery_address['notes'] }}</p>
                @endif
                @if (! $order->isPickup() && ! empty($order->delivery_quote['eta_label']))
                    <p style="margin:8px 0 0;color:#4a5566;">Estimated delivery: <strong style="color:#0b1e35;">{{ $order->delivery_quote['eta_label'] }}</strong></p>
                @endif
                @if ($order->stock_reserved_until)
                    <p style="margin:4px 0 0;color:#4a5566;">Items reserved until <strong style="color:#0b1e35;">{{ $order->stock_reserved_until->timezone(config('app.timezone'))->format('j M Y, g:ia') }}</strong>.</p>
                @endif
            </td>
        </tr>
    </table>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px;background-color:#eef4ff;border:1px solid #c9dbff;border-radius:12px;">
        <tr>
            <td style="padding:16px 18px;font-size:14px;line-height:22px;color:#0b1e35;">
                @if ($isCod)
                    <p style="margin:0 0 4px;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#0b66ff;">Pay on {{ $order->isPickup() ? 'collection' : 'delivery' }}</p>
                    <p style="margin:0;">{{ $codInstructions }}</p>
                @else
                    <p style="margin:0 0 4px;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#0b66ff;">Awaiting payment</p>
                    <p style="margin:0;">Complete your payment online with the secure link below. No payment has been taken yet, and your items stay reserved until your reservation window ends.</p>
                @endif
            </td>
        </tr>
    </table>

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 8px;">
        <tr>
            <td align="center" bgcolor="#0b66ff" style="border-radius:999px;">
                <a class="vc-btn" href="{{ $confirmationUrl }}" style="display:inline-block;padding:14px 26px;font-size:14px;font-weight:700;line-height:20px;color:#ffffff;text-decoration:none;border-radius:999px;">
                    {{ $isCod ? 'View order details' : 'View order & complete payment' }}
                </a>
            </td>
        </tr>
    </table>
    <p style="margin:0;font-size:12px;line-height:18px;color:#6d737e;">
        This private link is unique to your order and stays valid for {{ $linkDays }} days. Please do not share it.
    </p>
@endsection

@section('footer')
    <p style="margin:0;">Questions about your order? Just reply to this email or contact us at {{ config('storefront.contact.email') }}.</p>
@endsection
