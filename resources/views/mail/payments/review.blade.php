@extends('mail.layout')

@section('title', "Urgent: payment review — {$order->order_number}")
@section('eyebrow', 'Urgent — payment review')

@section('content')
    <h1 class="vc-email-h1" style="margin:0 0 10px;font-size:26px;line-height:32px;font-weight:800;letter-spacing:-0.02em;color:#0b1e35;">
        Payment review needed for {{ $order->order_number }}
    </h1>
    <p style="margin:0 0 20px;font-size:15px;line-height:24px;color:#4a5566;">
        A payment against this order could not be applied automatically. The order has been moved to
        <strong style="color:#0b1e35;">Payment under review</strong> and no status change was made to paid.
        Please check the payment in your provider dashboard before taking action.
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;background-color:#fff4ed;border:1px solid #f6c9a8;border-radius:12px;">
        <tr>
            <td style="padding:16px 18px;font-size:14px;line-height:22px;color:#0b1e35;">
                <p style="margin:0 0 4px;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#b34a12;">Why this was flagged</p>
                <p style="margin:0;">{{ $reason }}</p>
            </td>
        </tr>
    </table>

    @if ($payment)
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;background-color:#f7f9fe;border:1px solid #dbe4f3;border-radius:12px;">
            <tr>
                <td style="padding:16px 18px;font-size:14px;line-height:22px;color:#0b1e35;">
                    <p style="margin:0 0 6px;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#6d737e;">Payment attempt</p>
                    <p style="margin:0 0 2px;"><strong style="color:#0b1e35;">Reference:</strong> {{ $payment->reference }}</p>
                    <p style="margin:0 0 2px;"><strong style="color:#0b1e35;">Provider:</strong> {{ ucfirst($payment->provider) }} &middot; {{ $payment->methodLabel() ?? 'Unknown method' }}</p>
                    <p style="margin:0 0 2px;"><strong style="color:#0b1e35;">Payment status:</strong> {{ $payment->statusLabel() }}</p>
                    <p style="margin:0 0 2px;"><strong style="color:#0b1e35;">Amount on payment:</strong> {{ \App\Support\Kes::format((float) $payment->amount) }}</p>
                    <p style="margin:0 0 2px;"><strong style="color:#0b1e35;">Order total:</strong> {{ \App\Support\Kes::format((float) $order->total) }}</p>
                    @if ($payment->gateway_response)
                        <p style="margin:0 0 2px;"><strong style="color:#0b1e35;">Gateway response:</strong> {{ $payment->gateway_response }}</p>
                    @endif
                    @if ($payment->provider_transaction_id)
                        <p style="margin:0;"><strong style="color:#0b1e35;">Provider transaction:</strong> {{ $payment->provider_transaction_id }}</p>
                    @endif
                </td>
            </tr>
        </table>
    @else
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;background-color:#f7f9fe;border:1px solid #dbe4f3;border-radius:12px;">
            <tr>
                <td style="padding:16px 18px;font-size:14px;line-height:22px;color:#4a5566;">
                    No stored payment attempt matches this event yet. Check the provider dashboard using the order number
                    <strong style="color:#0b1e35;">{{ $order->order_number }}</strong>.
                </td>
            </tr>
        </table>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;background-color:#f7f9fe;border:1px solid #dbe4f3;border-radius:12px;">
        <tr>
            <td style="padding:16px 18px;font-size:14px;line-height:22px;color:#0b1e35;">
                <p style="margin:0 0 6px;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#6d737e;">Customer</p>
                <p style="margin:0 0 2px;font-weight:700;">{{ $order->customer_name }}</p>
                <p style="margin:0 0 2px;color:#4a5566;">{{ $order->customer_email }} &middot; {{ $order->customer_phone }}</p>
                <p style="margin:8px 0 0;color:#4a5566;">{{ $order->delivery_address['formatted'] ?? '' }}</p>
            </td>
        </tr>
    </table>

    @include('mail.orders.partials.items', ['order' => $order])

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 8px;">
        <tr>
            <td align="center" bgcolor="#b34a12" style="border-radius:999px;">
                <a class="vc-btn" href="{{ $adminUrl }}" style="display:inline-block;padding:14px 26px;font-size:14px;font-weight:700;line-height:20px;color:#ffffff;text-decoration:none;border-radius:999px;">
                    Review this order
                </a>
            </td>
        </tr>
    </table>
@endsection

@section('footer')
    <p style="margin:0;">Urgent alert sent to the store contact email configured in Vape Circuit admin settings.</p>
@endsection
