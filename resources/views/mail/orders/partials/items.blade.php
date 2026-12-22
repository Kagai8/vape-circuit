<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;border:1px solid #dbe4f3;border-radius:12px;">
    <tr>
        <td colspan="2" style="padding:12px 16px;background-color:#f7f9fe;border-radius:12px 12px 0 0;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#6d737e;">
            Order summary &middot; {{ $order->order_number }}
        </td>
    </tr>
    @foreach ($order->items as $item)
        <tr>
            <td style="padding:12px 16px;border-top:1px solid #eef2f9;font-size:14px;line-height:20px;color:#0b1e35;">
                <strong style="font-weight:700;">{{ $item->product_name }}</strong>
                @if ($item->variant_name)
                    <br><span style="font-size:12px;color:#6d737e;">{{ $item->variant_name }} &middot; {{ $item->sku }}</span>
                @endif
                <br><span style="font-size:12px;color:#6d737e;">Qty {{ $item->quantity }} &times; {{ \App\Support\Kes::format((float) $item->unit_price) }}</span>
            </td>
            <td align="right" valign="top" style="padding:12px 16px;border-top:1px solid #eef2f9;font-size:14px;line-height:20px;font-weight:700;color:#0b1e35;white-space:nowrap;">
                {{ \App\Support\Kes::format((float) $item->line_total) }}
            </td>
        </tr>
    @endforeach
    <tr>
        <td style="padding:10px 16px;border-top:1px solid #dbe4f3;font-size:13px;color:#6d737e;">Subtotal</td>
        <td align="right" style="padding:10px 16px;border-top:1px solid #dbe4f3;font-size:13px;color:#0b1e35;white-space:nowrap;">{{ \App\Support\Kes::format((float) $order->subtotal) }}</td>
    </tr>
    <tr>
        <td style="padding:10px 16px;border-top:1px solid #eef2f9;font-size:13px;color:#6d737e;">Delivery</td>
        <td align="right" style="padding:10px 16px;border-top:1px solid #eef2f9;font-size:13px;color:#0b1e35;white-space:nowrap;">{{ \App\Support\Kes::format((float) $order->delivery_fee) }}</td>
    </tr>
    <tr>
        <td style="padding:12px 16px;border-top:1px solid #dbe4f3;font-size:15px;font-weight:800;color:#0b1e35;">Total</td>
        <td align="right" style="padding:12px 16px;border-top:1px solid #dbe4f3;font-size:15px;font-weight:800;color:#0b1e35;white-space:nowrap;">{{ \App\Support\Kes::format((float) $order->total) }}</td>
    </tr>
</table>
