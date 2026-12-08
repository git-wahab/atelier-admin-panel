{{ $order->first_name }}, your order {{ $order->order_number }} has been cancelled.
@if ($explanation)

{{ $explanation }}
@endif

@include('mail.text.orders._items')

@if ($order->paid_at)
We will refund the payment for this order.
@else
No payment is due for this order.
@endif

If this is a surprise, reply to this email and we will look into it.

-- {{ \App\Models\Setting::value('brand_name', config('app.name')) }}
