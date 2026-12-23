<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Invoice {{ $order->order_number }} · Vape Circuit</title>
    <style>
        :root {
            --navy: #0b1e35;
            --ink: #0b1e35;
            --muted: #647084;
            --line: #dfe6f2;
            --soft: #f6f8fd;
            --electric: #0b66ff;
        }
        * { box-sizing: border-box; }
        html { -webkit-text-size-adjust: 100%; }
        body {
            margin: 0;
            background: #eef2f9;
            color: var(--ink);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Helvetica, Arial, sans-serif;
            font-size: 14px;
            line-height: 1.5;
        }
        .toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            max-width: 820px;
            margin: 0 auto;
            padding: 18px 16px 0;
        }
        .toolbar a {
            color: var(--muted);
            font-weight: 600;
            font-size: 13px;
            text-decoration: none;
            border: 1px solid var(--line);
            background: #fff;
            border-radius: 999px;
            padding: 8px 14px;
        }
        .toolbar button {
            appearance: none;
            border: 0;
            cursor: pointer;
            border-radius: 999px;
            background: var(--electric);
            color: #fff;
            font-weight: 700;
            font-size: 13px;
            padding: 10px 18px;
        }
        .sheet {
            max-width: 820px;
            margin: 16px auto 32px;
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 18px 40px -30px rgba(11, 30, 53, 0.45);
        }
        .sheet-head {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            gap: 16px;
            padding: 26px 28px;
            background: var(--navy);
            color: #fff;
        }
        .brand {
            font-size: 16px;
            font-weight: 800;
            letter-spacing: 0.14em;
            text-transform: uppercase;
        }
        .brand span { color: #7aa7ff; }
        .sheet-head h1 {
            margin: 14px 0 0;
            font-size: 24px;
            line-height: 1.15;
            letter-spacing: -0.02em;
        }
        .sheet-head p { margin: 4px 0 0; color: #9db6d6; font-size: 12.5px; }
        .head-meta { text-align: right; }
        .status-pill {
            display: inline-block;
            border-radius: 999px;
            padding: 4px 11px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.22);
        }
        .head-meta dl { margin: 12px 0 0; display: grid; gap: 4px; font-size: 12px; }
        .head-meta dt { color: #9db6d6; font-size: 10px; letter-spacing: 0.12em; text-transform: uppercase; }
        .head-meta dd { margin: 0; font-weight: 600; }
        .sheet-body { padding: 26px 28px 30px; }
        .parties {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 24px;
        }
        .panel {
            border: 1px solid var(--line);
            border-radius: 12px;
            padding: 14px 16px;
            min-width: 0;
        }
        .panel h2 {
            margin: 0 0 8px;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: var(--muted);
        }
        .panel p { margin: 0 0 2px; overflow-wrap: anywhere; }
        .panel .strong { font-weight: 700; }
        .panel .muted { color: var(--muted); }
        table.items { width: 100%; border-collapse: collapse; margin-top: 4px; }
        table.items th {
            text-align: left;
            font-size: 10px;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: var(--muted);
            border-bottom: 1px solid var(--line);
            padding: 0 8px 8px 0;
        }
        table.items th:last-child, table.items td:last-child { text-align: right; padding-right: 0; }
        table.items td { padding: 11px 8px 11px 0; border-bottom: 1px solid var(--line); vertical-align: top; }
        .item-name { font-weight: 700; }
        .item-meta { color: var(--muted); font-size: 12px; }
        .totals {
            margin-top: 16px;
            margin-left: auto;
            width: min(300px, 100%);
            display: grid;
            gap: 6px;
        }
        .totals div { display: flex; justify-content: space-between; gap: 16px; }
        .totals .grand {
            border-top: 1px solid var(--line);
            padding-top: 10px;
            margin-top: 4px;
            font-size: 17px;
            font-weight: 800;
        }
        .section { margin-top: 24px; }
        .section h2 {
            margin: 0 0 8px;
            font-size: 10px;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: var(--muted);
        }
        .section p { margin: 0 0 3px; }
        .note-box {
            margin-top: 22px;
            border: 1px solid var(--line);
            border-left: 3px solid var(--electric);
            border-radius: 10px;
            padding: 12px 14px;
            background: var(--soft);
            font-size: 13px;
        }
        .sheet-foot {
            border-top: 1px solid var(--line);
            padding: 16px 28px;
            background: var(--soft);
            color: var(--muted);
            font-size: 12px;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            gap: 8px;
        }
        @media (max-width: 640px) {
            .parties { grid-template-columns: 1fr; }
            .sheet-head, .sheet-body, .sheet-foot { padding-left: 18px; padding-right: 18px; }
            .head-meta { text-align: left; }
            .toolbar { padding-top: 12px; }
        }
        @media print {
            @page { margin: 14mm; }
            body { background: #fff; font-size: 12px; }
            .toolbar { display: none !important; }
            .sheet {
                margin: 0;
                max-width: none;
                border: 0;
                border-radius: 0;
                box-shadow: none;
            }
            .sheet-head {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .panel, .note-box, .sheet-foot {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            table.items tr { break-inside: avoid; }
        }
    </style>
</head>
<body>
    @php
        $addressLines = array_values(array_filter([
            $address['formatted'] ?? null,
        ]));
        $pickup = is_array($quote['pickup'] ?? null)
            ? $quote['pickup']
            : (is_array($address['store'] ?? null) ? $address['store'] : null);
        $isPickup = $order->isPickup();
        $hasCapturedPayment = $payment !== null && in_array($payment->status, ['successful', 'partially_refunded', 'refunded'], true);
    @endphp
    <div class="toolbar">
        <a href="{{ route('account.orders.show', ['order' => $order->order_number]) }}">&larr; Back to order</a>
        <button type="button" onclick="window.print()">Print invoice</button>
    </div>

    <article class="sheet">
        <header class="sheet-head">
            <div>
                <div class="brand">Vape<span>&nbsp;Circuit</span></div>
                <h1>Invoice</h1>
                <p>Order {{ $order->order_number }} &middot; {{ $order->statusLabel() }}</p>
            </div>
            <div class="head-meta">
                <span class="status-pill">{{ $order->statusLabel() }}</span>
                <dl>
                    <div>
                        <dt>Invoice number</dt>
                        <dd>{{ $order->order_number }}</dd>
                    </div>
                    <div>
                        <dt>Placed</dt>
                        <dd>{{ $placedAt ?? '—' }}</dd>
                    </div>
                    @if ($paidAt)
                        <div>
                            <dt>Paid</dt>
                            <dd>{{ $paidAt }}</dd>
                        </div>
                    @endif
                </dl>
            </div>
        </header>

        <div class="sheet-body">
            <div class="parties">
                <section class="panel">
                    <h2>Billed to</h2>
                    <p class="strong">{{ $order->customer_name }}</p>
                    <p>{{ $order->customer_email }}</p>
                    <p>{{ $order->customer_phone }}</p>
                </section>
                <section class="panel">
                    <h2>{{ $isPickup ? 'Pickup from store' : 'Delivery address' }}</h2>
                    @if ($isPickup)
                        @if (! empty($pickup['name']))
                            <p class="strong">{{ $pickup['name'] }}</p>
                        @endif
                        <p>
                            @if (! empty($pickup['address']))
                                {{ $pickup['address'] }}
                            @elseif (! empty($address['formatted']))
                                {{ $address['formatted'] }}
                            @else
                                {{ collect([$address['line1'] ?? null, $address['line2'] ?? null, $address['area'] ?? null, $address['city'] ?? null, $address['postal_code'] ?? null])->filter()->implode(', ') ?: '—' }}
                            @endif
                        </p>
                        @if (! empty($pickup['city']))
                            <p class="muted">{{ $pickup['city'] }}</p>
                        @endif
                        @if (! empty($pickup['phone']))
                            <p class="muted">{{ $pickup['phone'] }}</p>
                        @endif
                    @else
                        @if (! empty($address['name']))
                            <p class="strong">{{ $address['name'] }}</p>
                        @endif
                        <p>
                            @if (! empty($address['formatted']))
                                {{ $address['formatted'] }}
                            @else
                                {{ collect([$address['line1'] ?? null, $address['line2'] ?? null, $address['area'] ?? null, $address['city'] ?? null, $address['postal_code'] ?? null])->filter()->implode(', ') ?: '—' }}
                            @endif
                        </p>
                        @if (! empty($address['phone']))
                            <p class="muted">{{ $address['phone'] }}</p>
                        @endif
                    @endif
                </section>
            </div>

            <table class="items">
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>Qty</th>
                        <th>Unit price</th>
                        <th>Line total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $item)
                        <tr>
                            <td>
                                <div class="item-name">{{ $item->product_name }}</div>
                                <div class="item-meta">
                                    {{ $item->variant_name ?? 'Standard' }} &middot; {{ $item->sku }}
                                </div>
                            </td>
                            <td>{{ $item->quantity }}</td>
                            <td>{{ \App\Support\Kes::format($item->unit_price) }}</td>
                            <td class="strong">{{ \App\Support\Kes::format($item->line_total) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="totals">
                <div>
                    <span>Subtotal</span>
                    <span>{{ \App\Support\Kes::format($order->subtotal) }}</span>
                </div>
                <div>
                    <span>{{ $isPickup ? 'Pickup' : 'Delivery' }}{{ ! empty($quote['provider_label']) ? ' ('.$quote['provider_label'].')' : '' }}</span>
                    <span>{{ $isPickup ? 'Free' : \App\Support\Kes::format($order->delivery_fee) }}</span>
                </div>
                <div class="grand">
                    <span>Total</span>
                    <span>{{ \App\Support\Kes::format($order->total) }}</span>
                </div>
            </div>

            <section class="section">
                <h2>Payment</h2>
                @if ($payment !== null)
                    <p>
                        <strong>{{ $payment->statusLabel() }}</strong>
                        &middot; {{ \App\Support\Kes::format($payment->amount) }}
                        @if ($payment->methodLabel())
                            &middot; {{ $payment->methodLabel() }}
                        @endif
                        &middot; {{ $paymentProviderLabel }}
                    </p>
                    <p class="muted">
                        Reference {{ $payment->reference }}
                        @if ($payment->paid_at)
                            &middot; paid {{ $paidAt ?? '—' }}
                        @endif
                    </p>
                    @if ((float) $payment->refunded_amount > 0)
                        <p class="muted">
                            Refunded {{ \App\Support\Kes::format($payment->refunded_amount) }}
                            @if ($payment->refund_reference)
                                &middot; ref {{ $payment->refund_reference }}
                            @endif
                            @if ($refundedAt)
                                &middot; {{ $refundedAt }}
                            @endif
                        </p>
                    @endif
                @else
                    <p class="muted">No payment was started for this order.</p>
                @endif
                @if ($order->status === 'cancelled')
                    <p class="muted">
                        This order was cancelled.
                        @if ($hasCapturedPayment)
                            A captured payment of {{ \App\Support\Kes::format($payment->amount) }} requires a refund from the payment provider.
                        @else
                            No payment was captured.
                        @endif
                    </p>
                @endif
            </section>

            <section class="section">
                <h2>{{ $isPickup ? 'Pickup & fulfilment' : 'Delivery & fulfilment' }}</h2>
                <p>
                    {{ $quote['provider_label'] ?? ($isPickup ? 'Pickup from store' : 'Delivery') }}
                    @if (! empty($quote['eta_label']))
                        &middot; {{ $quote['eta_label'] }}
                    @endif
                    @if (! empty($order->delivery_quote_id))
                        &middot; quote {{ $order->delivery_quote_id }}
                    @endif
                </p>
                @if ($order->courier_name || $order->tracking_reference)
                    <p>
                        @if ($order->courier_name)
                            Courier: {{ $order->courier_name }}
                        @endif
                        @if ($order->courier_name && $order->tracking_reference)
                            &middot;
                        @endif
                        @if ($order->tracking_reference)
                            Tracking: {{ $order->tracking_reference }}
                        @endif
                    </p>
                @endif
                @if ($dispatchedAt)
                    <p>Dispatched {{ $dispatchedAt }}</p>
                @endif
                @if ($deliveredAt)
                    <p>
                        Delivered {{ $deliveredAt }}
                        @if ($order->delivered_to)
                            &middot; received by {{ $order->delivered_to }}
                        @endif
                    </p>
                @endif
                @if ($cancelledAt)
                    <p>Cancelled {{ $cancelledAt }}</p>
                @endif
                @if ($order->delivery_notes)
                    <p class="muted">Delivery notes: {{ $order->delivery_notes }}</p>
                @endif
                @if (($isPickup || $pickup !== null) && $pickup && ! empty($pickup['address']))
                    <p class="muted">
                        {{ $isPickup ? 'Collect from' : 'Pickup point' }}:
                        {{ $pickup['name'] ?? 'Vape Circuit' }}
                        &middot; {{ $pickup['address'] }}
                        @if (! empty($pickup['city']))
                            &middot; {{ $pickup['city'] }}
                        @endif
                        @if (! empty($pickup['phone']))
                            &middot; {{ $pickup['phone'] }}
                        @endif
                    </p>
                @endif
            </section>

            <div class="note-box">
                This invoice is issued by Vape Circuit, Nairobi, Kenya. Keep it for your records.
                Questions about this order? Email
                <strong>{{ $contactEmail !== '' ? $contactEmail : 'support@vapecircuit.co.ke' }}</strong>
                and quote order {{ $order->order_number }}.
            </div>
        </div>

        <footer class="sheet-foot">
            <span>Vape Circuit &middot; Nairobi, Kenya</span>
            <span>Invoice {{ $order->order_number }}</span>
        </footer>
    </article>
</body>
</html>
