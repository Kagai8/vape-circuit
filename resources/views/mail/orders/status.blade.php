@extends('mail.layout')

@php
    $eyebrow = match ($status) {
        \App\Models\Order::STATUS_PAID => 'Payment confirmed',
        \App\Models\Order::STATUS_PROCESSING => 'Processing',
        \App\Models\Order::STATUS_DISPATCHED => $order->isPickup() ? 'Ready for pickup' : 'Dispatched',
        \App\Models\Order::STATUS_DELIVERED => $order->isPickup() ? 'Collected' : 'Delivered',
        \App\Models\Order::STATUS_CANCELLED => 'Order cancelled',
        default => 'Order update',
    };
@endphp

@section('title', "Order {$order->order_number} — {$statusLabel}")
@section('eyebrow', $eyebrow)

@section('content')
    @php
        $isPickup = $order->isPickup();
        $headline = match ($status) {
            \App\Models\Order::STATUS_PAID => "Order {$order->order_number} is confirmed and paid.",
            \App\Models\Order::STATUS_PROCESSING => "Order {$order->order_number} is being prepared.",
            \App\Models\Order::STATUS_DISPATCHED => $isPickup ? "Order {$order->order_number} is ready for pickup." : "Order {$order->order_number} is on its way.",
            \App\Models\Order::STATUS_DELIVERED => $isPickup ? "Order {$order->order_number} has been collected." : "Order {$order->order_number} has been delivered.",
            \App\Models\Order::STATUS_CANCELLED => "Order {$order->order_number} has been cancelled.",
            default => "Order {$order->order_number} — {$statusLabel}",
        };
        $intro = match ($status) {
            \App\Models\Order::STATUS_PAID => $isPickup
                ? "Thanks, {$order->customer_name}. Your payment is confirmed and we are preparing your order for pickup."
                : "Thanks, {$order->customer_name}. Your payment is confirmed and we are preparing your order for delivery.",
            \App\Models\Order::STATUS_PROCESSING => $isPickup
                ? "Good news, {$order->customer_name} — our team is packing your order and getting it ready for collection."
                : "Good news, {$order->customer_name} — our team is packing your order and getting it ready for dispatch.",
            \App\Models\Order::STATUS_DISPATCHED => $isPickup
                ? "Hi {$order->customer_name}, your order is ready to collect at the store."
                : "Hi {$order->customer_name}, your order has left our hands and is on the way to you.",
            \App\Models\Order::STATUS_DELIVERED => $isPickup
                ? "Thanks, {$order->customer_name}. Your order was collected. We hope you enjoy it."
                : "Thanks, {$order->customer_name}. Your order was delivered successfully. We hope you enjoy it.",
            \App\Models\Order::STATUS_CANCELLED => "Hi {$order->customer_name}, your order has been cancelled and no further action is needed from you right now.",
            default => "Hi {$order->customer_name}, your order status is now {$statusLabel}.",
        };
        $accent = $status === \App\Models\Order::STATUS_CANCELLED ? '#8a3b3b' : '#0b66ff';
        $accentBg = $status === \App\Models\Order::STATUS_CANCELLED ? '#fff4f4' : '#eef4ff';
        $accentBorder = $status === \App\Models\Order::STATUS_CANCELLED ? '#f1c7c7' : '#c9dbff';
    @endphp

    <h1 class="vc-email-h1" style="margin:0 0 10px;font-size:26px;line-height:32px;font-weight:800;letter-spacing:-0.02em;color:#0b1e35;">
        {{ $headline }}
    </h1>
    <p style="margin:0 0 22px;font-size:15px;line-height:24px;color:#4a5566;">
        {{ $intro }}
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;background-color:{{ $accentBg }};border:1px solid {{ $accentBorder }};border-radius:12px;">
        <tr>
            <td style="padding:16px 18px;font-size:14px;line-height:22px;color:#0b1e35;">
                <p style="margin:0 0 4px;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:{{ $accent }};">
                    {{ $statusLabel }}
                </p>
                @if ($status === \App\Models\Order::STATUS_CANCELLED)
                    @if ($note)
                        <p style="margin:0 0 4px;"><strong style="color:#0b1e35;">Reason:</strong> {{ $note }}</p>
                    @endif
                    @if ($order->stock_released_at)
                        <p style="margin:0 0 4px;">Any reserved items for this order have been returned to stock.</p>
                    @endif
                    @if ($hasCapturedPayment)
                        <p style="margin:0;">If you have already paid for this order, our team will contact you about your refund.</p>
                    @else
                        <p style="margin:0;">No payment was captured for this cancelled order.</p>
                    @endif
                @elseif ($status === \App\Models\Order::STATUS_DISPATCHED)
                    @if ($order->isPickup())
                        <p style="margin:0 0 3px;">Your order is ready for collection at <strong style="color:#0b1e35;">{{ $order->delivery_quote['pickup']['name'] ?? 'the store' }}</strong>.</p>
                        <p style="margin:0;">{{ $order->delivery_address['formatted'] ?? '' }}</p>
                    @else
                        @if ($order->courier_name)
                            <p style="margin:0 0 3px;"><strong style="color:#0b1e35;">Courier:</strong> {{ $order->courier_name }}</p>
                        @endif
                        @if ($order->tracking_reference)
                            <p style="margin:0 0 3px;"><strong style="color:#0b1e35;">Tracking reference:</strong> {{ $order->tracking_reference }}</p>
                        @endif
                        @if ($order->dispatched_at)
                            <p style="margin:0;"><strong style="color:#0b1e35;">Dispatched:</strong> {{ $order->dispatched_at->timezone(config('app.timezone'))->format('j M Y, g:ia') }}</p>
                        @endif
                    @endif
                @elseif ($status === \App\Models\Order::STATUS_DELIVERED)
                    @if ($order->delivered_at)
                        <p style="margin:0 0 3px;"><strong style="color:#0b1e35;">{{ $order->isPickup() ? 'Collected' : 'Delivered' }}:</strong> {{ $order->delivered_at->timezone(config('app.timezone'))->format('j M Y, g:ia') }}</p>
                    @endif
                    @if ($order->delivered_to)
                        <p style="margin:0;"><strong style="color:#0b1e35;">{{ $order->isPickup() ? 'Collected by' : 'Received by' }}:</strong> {{ $order->delivered_to }}</p>
                    @endif
                @elseif ($status === \App\Models\Order::STATUS_PROCESSING)
                    <p style="margin:0;">We will email you again as soon as your order is {{ $order->isPickup() ? 'ready for pickup' : 'dispatched' }}.</p>
                @elseif ($status === \App\Models\Order::STATUS_PAID)
                    <p style="margin:0;">{{ $order->isPickup() ? 'We are getting your pickup order ready.' : 'We are getting your delivery ready.' }} You can track progress from your order page.</p>
                @else
                    <p style="margin:0;">{{ $order->statusLabel() }}</p>
                @endif
            </td>
        </tr>
    </table>

    @include('mail.orders.partials.items', ['order' => $order])

    @if ($status !== \App\Models\Order::STATUS_CANCELLED)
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
                    @else
                        <p style="margin:0 0 6px;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#6d737e;">Delivering to</p>
                        <p style="margin:0 0 2px;font-weight:700;">{{ $order->delivery_address['name'] ?? $order->customer_name }}</p>
                        <p style="margin:0 0 2px;">{{ $order->delivery_address['formatted'] ?? '' }}</p>
                    @endif
                    <p style="margin:0 0 2px;color:#4a5566;">{{ $order->customer_phone }} &middot; {{ $order->customer_email }}</p>
                    @if (! empty($order->delivery_address['notes']))
                        <p style="margin:6px 0 0;color:#4a5566;"><strong style="color:#0b1e35;">Notes:</strong> {{ $order->delivery_address['notes'] }}</p>
                    @endif
                    @if (! $order->isPickup() && ! empty($order->delivery_quote['eta_label']))
                        <p style="margin:8px 0 0;color:#4a5566;">Estimated delivery: <strong style="color:#0b1e35;">{{ $order->delivery_quote['eta_label'] }}</strong></p>
                    @endif
                </td>
            </tr>
        </table>
    @endif

    @if ($note && $status !== \App\Models\Order::STATUS_CANCELLED)
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;background-color:#f7f9fe;border:1px solid #dbe4f3;border-radius:12px;">
            <tr>
                <td style="padding:16px 18px;font-size:14px;line-height:22px;color:#0b1e35;">
                    <p style="margin:0 0 4px;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#6d737e;">Note from our team</p>
                    <p style="margin:0;color:#4a5566;">{{ $note }}</p>
                </td>
            </tr>
        </table>
    @endif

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
