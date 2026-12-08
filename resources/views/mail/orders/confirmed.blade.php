<x-mail.layout
    :title="'Order '.$order->order_number.' confirmed'"
    preheader="We have confirmed your order."
>
    <p style="margin:0 0 16px;font-size:15px;">Thank you, {{ $order->first_name }}. Your order is confirmed.</p>
    @if ($order->status->isOpen() && $order->paid_at === null)
        <p style="margin:0 0 20px;font-size:14px;">
            {{ \App\Models\Order::CASH_ON_DELIVERY_INSTRUCTIONS }}
        </p>
    @endif

    <x-mail.items :order="$order" />
</x-mail.layout>
