@extends('mail.layout')

@section('title', "Payment received — {$order->order_number}")
@section('eyebrow', 'Payment confirmed')

@section('content')
    <h1 class="vc-email-h1" style="margin:0 0 10px;font-size:26px;line-height:32px;font-weight:800;letter-spacing:-0.02em;color:#0b1e35;">
        Payment received — order {{ $order->order_number }} is confirmed.
    </h1>
    <p style="margin:0 0 22px;font-size:15px;line-height:24px;color:#4a5566;">
        Thanks, {{ $order->customer_name }}. We have received
        <strong style="color:#0b1e35;">{{ \App\Support\Kes::format((float) $order->total) }}</strong>
        for your order. Your items are confirmed and we are getting your {{ $order->isPickup() ? 'pickup' : 'delivery' }} ready.
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;background-color:#effaf4;border:1px solid #b8e8cf;border-radius:12px;">
        <tr>
            <td style="padding:16px 18px;font-size:14px;line-height:22px;color:#0b1e35;">
                <p style="margin:0 0 6px;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#1c7c54;">Payment details</p>
                <p style="margin:0 0 2px;"><strong style="color:#0b1e35;">Reference:</strong> {{ $payment->reference }}</p>
                <p style="margin:0 0 2px;"><strong style="color:#0b1e35;">Method:</strong> {{ $payment->methodLabel() ?? ucfirst($payment->provider) }}</p>
                <p style="margin:0 0 2px;"><strong style="color:#0b1e35;">Paid:</strong> {{ ($payment->paid_at ?? $order->paid_at ?? now())->timezone(config('app.timezone'))->format('j M Y, g:ia') }}</p>
                <p style="margin:0;"><strong style="color:#0b1e35;">Amount:</strong> {{ \App\Support\Kes::format((float) $payment->amount) }}</p>
            </td>
        </tr>
    </table>

    @include('mail.orders.partials.items', ['order' => $order])

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;background-color:#f7f9fe;border:1px solid #dbe4f3;border-radius:12px;">
        <tr>
            <td style="padding:16px 18px;font-size:14px;line-height:22px;color:#0b1e35;">
                @if ($order->isPickup())
                    @php($pickup = $order->delivery_quote['pickup'] ?? ($order->delivery_address['store'] ?? []))
                    <p style="margin:0 0 6px;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#6d737e;">Pickup at</p>
                    <p style="margin:0 0 2px;font-weight:700;">{{ $pickup['name'] ?? 'Vape Circuit' }}</p>
                    <p style="margin:0 0 2px;">{{ $order->delivery_address['formatted'] ?? '' }}</p>
                    @if (! empty($pickup['phone']))
                        <p style="margin:0 0 2px;color:#4a5566;">{{ $pickup['phone'] }}</p>
                    @endif
                    <p style="margin:8px 0 0;color:#4a5566;">Collection: <strong style="color:#0b1e35;">{{ $order->delivery_quote['eta_label'] ?? 'Ready for collection' }}</strong> — we will let you know when it is ready.</p>
                @else
                    <p style="margin:0 0 6px;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#6d737e;">Delivering to</p>
                    <p style="margin:0 0 2px;font-weight:700;">{{ $order->delivery_address['name'] ?? $order->customer_name }}</p>
                    <p style="margin:0 0 2px;">{{ $order->delivery_address['formatted'] ?? '' }}</p>
                    @if (! empty($order->delivery_quote['eta_label']))
                        <p style="margin:8px 0 0;color:#4a5566;">Estimated delivery: <strong style="color:#0b1e35;">{{ $order->delivery_quote['eta_label'] }}</strong></p>
                    @endif
                @endif
                <p style="margin:0 0 2px;color:#4a5566;">{{ $order->customer_phone }} &middot; {{ $order->customer_email }}</p>
                @if (! empty($order->delivery_address['notes']))
                    <p style="margin:6px 0 0;color:#4a5566;"><strong style="color:#0b1e35;">Notes:</strong> {{ $order->delivery_address['notes'] }}</p>
                @endif
            </td>
        </tr>
    </table>

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 8px;">
        <tr>
            <td align="center" bgcolor="#0b66ff" style="border-radius:999px;">
                <a class="vc-btn" href="{{ $orderUrl }}" style="display:inline-block;padding:14px 26px;font-size:14px;font-weight:700;line-height:20px;color:#ffffff;text-decoration:none;border-radius:999px;">
                    View your order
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
