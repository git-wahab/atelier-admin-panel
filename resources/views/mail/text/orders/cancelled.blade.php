{{ $order->first_name }}, your order {{ $order->order_number }} has been cancelled.
@if ($explanation)

{{ $explanation }}
@endif

@include('mail.text.orders._items')

You have not been charged for this order. If you had already paid, we will
refund you.

If this is a surprise, reply to this email and we will look into it.

-- {{ \App\Models\Setting::value('brand_name', config('app.name')) }}
