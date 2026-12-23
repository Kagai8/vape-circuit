@extends('mail.layout')

@section('title', "Paid order — {$order->order_number}")
@section('eyebrow', 'Paid order')

@section('content')
    <h1 class="vc-email-h1" style="margin:0 0 10px;font-size:26px;line-height:32px;font-weight:800;letter-spacing:-0.02em;color:#0b1e35;">
        Order {{ $order->order_number }} has been paid
    </h1>
    <p style="margin:0 0 22px;font-size:15px;line-height:24px;color:#4a5566;">
        Payment for this order has been confirmed and the stock is reserved for fulfilment.
        You can start preparing the {{ $order->isPickup() ? 'pickup' : 'delivery' }}.
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;background-color:#effaf4;border:1px solid #b8e8cf;border-radius:12px;">
        <tr>
            <td style="padding:16px 18px;font-size:14px;line-height:22px;color:#0b1e35;">
                <p style="margin:0 0 6px;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#1c7c54;">Payment details</p>
                <p style="margin:0 0 2px;"><strong style="color:#0b1e35;">Reference:</strong> {{ $payment->reference }}</p>
                <p style="margin:0 0 2px;"><strong style="color:#0b1e35;">Provider:</strong> {{ ucfirst($payment->provider) }} &middot; {{ $payment->methodLabel() ?? 'Unknown method' }}</p>
                <p style="margin:0 0 2px;"><strong style="color:#0b1e35;">Paid:</strong> {{ ($payment->paid_at ?? $order->paid_at ?? now())->timezone(config('app.timezone'))->format('j M Y, g:ia') }}</p>
                <p style="margin:0;"><strong style="color:#0b1e35;">Amount:</strong> {{ \App\Support\Kes::format((float) $payment->amount) }}</p>
            </td>
        </tr>
    </table>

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
                    Open this order in admin
                </a>
            </td>
        </tr>
    </table>
@endsection

@section('footer')
    <p style="margin:0;">This alert was sent to the store contact email configured in Vape Circuit admin settings.</p>
@endsection
