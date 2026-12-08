Thank you, {{ $order->first_name }}. Your order {{ $order->order_number }} is confirmed.
@if ($order->status->isOpen() && $order->paid_at === null)

{{ \App\Models\Order::CASH_ON_DELIVERY_INSTRUCTIONS }}
@endif

@include('mail.text.orders._items')

-- {{ \App\Models\Setting::value('brand_name', config('app.name')) }}
