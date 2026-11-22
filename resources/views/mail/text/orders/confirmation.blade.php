Thank you, {{ $order->first_name }}.

YOUR ORDER NUMBER: {{ $order->order_number }}

Keep this email. You will need this number and your email address to look
the order up.
@if (trim($paymentInstructions) !== '')

HOW TO PAY
{{ trim($paymentInstructions) }}
@endif

WHAT YOU ORDERED
@include('mail.text.orders._items')

DELIVERY ADDRESS
{{ $order->fullName() }}
{{ $order->address_line1 }}
@if ($order->address_line2){{ $order->address_line2 }}
@endif
{{ $order->city }}
{{ $order->postcode }}
{{ $order->country }}

If anything here is wrong, reply to this email and we will put it right
before it ships.

-- {{ \App\Models\Setting::value('brand_name', config('app.name')) }}
