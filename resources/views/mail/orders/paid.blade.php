<x-mail.layout
    :title="'Payment received for '.$order->order_number"
    preheader="We have your payment for {{ $order->order_number }}."
>
    <p style="margin:0 0 16px;font-size:15px;">Thank you, {{ $order->first_name }} — we have your payment.</p>

    <p style="margin:0 0 20px;font-size:14px;">
        Order <strong>{{ $order->order_number }}</strong>,
        {{ \App\Support\Money::format($order->total_minor) }}.
        We will email you again with tracking as soon as it is on its way.
    </p>

    <x-mail.items :order="$order" />
</x-mail.layout>
