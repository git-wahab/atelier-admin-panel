@props(['order'])

{{-- Written as a table because a mail client is the one place a table is
     still the right tool: float and flex are unreliable, and this is tabular
     anyway — a line, a quantity and a price. --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:0 0 20px;">
    <tbody>
        @foreach ($order->items as $item)
            <tr>
                <td style="padding:8px 0;border-bottom:1px solid #eeece8;font-size:14px;">
                    {{ $item->product_name }}<br>
                    <span style="color:#6b6b6b;font-size:13px;">
                        Size {{ $item->size }} · {{ $item->qty }} ×
                        {{ \App\Support\Money::format($item->unit_price_minor) }}
                    </span>
                </td>
                <td style="padding:8px 0;border-bottom:1px solid #eeece8;font-size:14px;text-align:right;white-space:nowrap;vertical-align:top;">
                    {{ \App\Support\Money::format($item->line_total_minor) }}
                </td>
            </tr>
        @endforeach

        @php
            /* Only the rows that carry a figure. A "Discount $0.00" line
               invites the question of which discount, and there was none. */
            $rows = array_filter([
                ['Subtotal', $order->subtotal_minor, true],
                ['Discount'.($order->discount_code ? ' ('.$order->discount_code.')' : ''), -$order->discount_minor, $order->discount_minor > 0],
                ['Shipping', $order->shipping_minor, $order->shipping_minor > 0],
                ['Tax', $order->tax_minor, $order->tax_minor > 0],
            ], fn (array $row) => $row[2]);
        @endphp

        @foreach ($rows as $row)
            <tr>
                <td style="padding:6px 0;font-size:13px;color:#6b6b6b;">{{ $row[0] }}</td>
                <td style="padding:6px 0;font-size:13px;color:#6b6b6b;text-align:right;white-space:nowrap;">
                    {{ \App\Support\Money::format($row[1]) }}
                </td>
            </tr>
        @endforeach

        <tr>
            <td style="padding:10px 0 0;border-top:1px solid #d9d6d0;font-size:15px;font-weight:600;">Total</td>
            <td style="padding:10px 0 0;border-top:1px solid #d9d6d0;font-size:15px;font-weight:600;text-align:right;white-space:nowrap;">
                {{ \App\Support\Money::format($order->total_minor) }}
            </td>
        </tr>
    </tbody>
</table>
