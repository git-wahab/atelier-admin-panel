Your order is on its way, {{ $order->first_name }}.

Carrier: {{ $order->tracking_carrier }}
Tracking number: {{ $order->tracking_number }}
@if ($trackingUrl)
Track it: {{ $trackingUrl }}
@endif

Going to {{ $order->fullName() }}, {{ $order->address_line1 }}, {{ $order->city }} {{ $order->postcode }}.

@if ($order->paid_at === null)
{{ \App\Models\Order::CASH_ON_DELIVERY_INSTRUCTIONS }}
@endif

Your order number is {{ $order->order_number }}.

-- {{ \App\Models\Setting::value('brand_name', config('app.name')) }}
