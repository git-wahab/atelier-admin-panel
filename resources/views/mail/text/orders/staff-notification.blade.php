{{ $order->order_number }} — {{ \App\Support\Money::format($order->total_minor) }} from {{ $order->fullName() }}.

@include('mail.text.orders._items')

Open in the panel: {{ route('admin.orders.show', $order) }}

{{ $order->email }} · placed {{ $order->created_at->format('j M Y, H:i') }}
