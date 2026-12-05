Thank you, {{ $order->first_name }} — we have your payment.

Order {{ $order->order_number }}, {{ \App\Support\Money::format($order->total_minor) }}.
We will email you again with tracking as soon as it is on its way.

@include('mail.text.orders._items')

-- {{ \App\Models\Setting::value('brand_name', config('app.name')) }}
