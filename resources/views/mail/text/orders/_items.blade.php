@foreach ($order->items as $item)
- {{ $item->product_name }} ({{ $item->size }}) x{{ $item->qty }}  {{ \App\Support\Money::format($item->line_total_minor) }}
@endforeach

Subtotal: {{ \App\Support\Money::format($order->subtotal_minor) }}
@if ($order->discount_minor > 0)
Discount{{ $order->discount_code ? ' ('.$order->discount_code.')' : '' }}: -{{ \App\Support\Money::format($order->discount_minor) }}
@endif
@if ($order->shipping_minor > 0)
Shipping: {{ \App\Support\Money::format($order->shipping_minor) }}
@endif
@if ($order->tax_minor > 0)
Tax: {{ \App\Support\Money::format($order->tax_minor) }}
@endif
Total: {{ \App\Support\Money::format($order->total_minor) }}
