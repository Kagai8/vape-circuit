<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Packing slip {{ $order->order_number }} · Vape Circuit</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #eef2f9;
            color: #0b1e35;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Helvetica, Arial, sans-serif;
            font-size: 14px;
            line-height: 1.5;
        }
        .toolbar {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            max-width: 820px;
            margin: 0 auto;
            padding: 18px 16px 0;
        }
        .toolbar a {
            color: #647084;
            font-weight: 600;
            font-size: 13px;
            text-decoration: none;
            border: 1px solid #dfe6f2;
            background: #fff;
            border-radius: 999px;
            padding: 8px 14px;
        }
        .toolbar button {
            appearance: none;
            border: 0;
            cursor: pointer;
            border-radius: 999px;
            background: #0b66ff;
            color: #fff;
            font-weight: 700;
            font-size: 13px;
            padding: 10px 18px;
        }
        .sheet {
            max-width: 820px;
            margin: 16px auto 32px;
            background: #fff;
            border: 1px solid #dfe6f2;
            border-radius: 16px;
            overflow: hidden;
        }
        .head {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            gap: 14px;
            padding: 24px 28px;
            background: #0b1e35;
            color: #fff;
        }
        .brand { font-size: 15px; font-weight: 800; letter-spacing: 0.14em; text-transform: uppercase; }
        .head h1 { margin: 10px 0 0; font-size: 23px; letter-spacing: -0.02em; }
        .head p { margin: 4px 0 0; color: #9db6d6; font-size: 12.5px; }
        .head-meta { text-align: right; font-size: 12.5px; }
        .head-meta strong { display: block; font-size: 18px; }
        .body { padding: 24px 28px 30px; }
        .panels { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; margin-bottom: 22px; }
        .panel { border: 1px solid #dfe6f2; border-radius: 12px; padding: 14px 16px; min-width: 0; }
        .panel h2 { margin: 0 0 8px; font-size: 10px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: #647084; }
        .panel p { margin: 0 0 3px; overflow-wrap: anywhere; }
        .muted { color: #647084; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: 10px; letter-spacing: 0.12em; text-transform: uppercase; color: #647084; border-bottom: 1px solid #dfe6f2; padding: 0 8px 8px 0; }
        th:last-child, td:last-child { text-align: right; padding-right: 0; }
        td { padding: 11px 8px 11px 0; border-bottom: 1px solid #dfe6f2; vertical-align: top; }
        .check { width: 28px; font-size: 18px; color: #647084; }
        .item-name { font-weight: 700; }
        .item-meta { color: #647084; font-size: 12px; }
        .qty { font-weight: 800; font-size: 16px; }
        .notes { margin-top: 20px; border: 1px dashed #cbd6e6; border-radius: 12px; padding: 14px 16px; }
        .notes h2 { margin: 0 0 6px; font-size: 10px; letter-spacing: 0.14em; text-transform: uppercase; color: #647084; }
        .foot { margin-top: 22px; font-size: 12px; color: #647084; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; border: 0; border-radius: 0; max-width: none; }
        }
        @media (max-width: 640px) {
            .panels { grid-template-columns: minmax(0, 1fr); }
            .head, .body { padding-left: 18px; padding-right: 18px; }
            .head-meta { text-align: left; }
        }
    </style>
</head>
<body>
    @php
        $address = is_array($order->delivery_address) ? $order->delivery_address : [];
        $formatted = $address['formatted'] ?? implode(', ', array_filter([
            $address['line1'] ?? null,
            $address['area'] ?? null,
            $address['city'] ?? null,
        ]));
        $isPickup = $order->delivery_method === 'pickup';
        $quote = is_array($order->delivery_quote) ? $order->delivery_quote : [];
        $pickup = $quote['pickup'] ?? null;
    @endphp

    <div class="toolbar">
        <a href="{{ route('admin.orders.show', ['order' => $order]) }}">← Back to order {{ $order->order_number }}</a>
        <button type="button" onclick="window.print()">Print packing slip</button>
    </div>

    <main class="sheet">
        <header class="head">
            <div>
                <div class="brand">Vape Circuit</div>
                <h1>Packing slip</h1>
                <p>{{ $isPickup ? 'Customer pickup' : 'Delivery' }} · Placed {{ $order->placed_at?->timezone(config('app.timezone'))->format('j M Y, g:ia') ?? '—' }}</p>
            </div>
            <div class="head-meta">
                <span>Order</span>
                <strong>{{ $order->order_number }}</strong>
                <p>Status: {{ $order->statusLabel() }}</p>
            </div>
        </header>

        <div class="body">
            <div class="panels">
                <section class="panel">
                    <h2>{{ $isPickup ? 'Collection point' : 'Deliver to' }}</h2>
                    @if ($isPickup)
                        @if (is_array($pickup))
                            <p><strong>{{ $pickup['name'] ?? 'Vape Circuit' }}</strong></p>
                            <p>{{ $pickup['address'] ?? '' }}{{ ! empty($pickup['city']) ? ', '.$pickup['city'] : '' }}</p>
                            @if (! empty($pickup['phone']))<p class="muted">{{ $pickup['phone'] }}</p>@endif
                        @else
                            <p>Customer will collect from the store.</p>
                        @endif
                    @else
                        <p><strong>{{ $order->customer_name }}</strong></p>
                        <p>{{ $formatted !== '' ? $formatted : 'Address on file' }}</p>
                        @if (! empty($address['postal_code']))<p class="muted">{{ $address['postal_code'] }}</p>@endif
                    @endif
                    <p class="muted">{{ $order->customer_phone }}</p>
                </section>
                <section class="panel">
                    <h2>Courier &amp; contact</h2>
                    <p><strong>{{ $order->courier_name ?: 'Not assigned yet' }}</strong></p>
                    <p>Tracking: {{ $order->tracking_reference ?: '—' }}</p>
                    <p>Customer: {{ $order->customer_name }}</p>
                    <p class="muted">{{ $order->customer_email }}</p>
                    @if ($order->delivered_to)
                        <p class="muted">Received by: {{ $order->delivered_to }}</p>
                    @endif
                </section>
            </div>

            <table>
                <thead>
                    <tr>
                        <th class="check">✓</th>
                        <th>Item</th>
                        <th>SKU</th>
                        <th>Qty</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $item)
                        <tr>
                            <td class="check">☐</td>
                            <td>
                                <div class="item-name">{{ $item->product_name }}</div>
                                @if ($item->variant_name)
                                    <div class="item-meta">{{ $item->variant_name }}</div>
                                @endif
                            </td>
                            <td class="item-meta">{{ $item->sku }}</td>
                            <td class="qty">{{ $item->quantity }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            @if ($order->delivery_notes)
                <section class="notes">
                    <h2>Customer / delivery notes</h2>
                    <p style="margin:0">{{ $order->delivery_notes }}</p>
                </section>
            @endif

            <p class="foot">Packed by: ____________________ &nbsp;&nbsp; Checked by: ____________________ &nbsp;&nbsp; Date: ______________</p>
        </div>
    </main>
</body>
</html>
