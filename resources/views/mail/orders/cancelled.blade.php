<x-mail.layout
    :title="$order->order_number.' has been cancelled'"
    preheader="{{ $order->order_number }} has been cancelled."
>
    <p style="margin:0 0 16px;font-size:15px;">
        {{ $order->first_name }}, your order <strong>{{ $order->order_number }}</strong> has been cancelled.
    </p>

    @if ($explanation)
        <p style="margin:0 0 20px;font-size:14px;">{{ $explanation }}</p>
    @endif

    <x-mail.items :order="$order" />

    {{-- Said plainly, because the unanswered question after a cancellation
         email is always the same one. --}}
    <p style="margin:0 0 16px;font-size:14px;">
        @if ($order->paid_at)
            We will refund the payment for this order.
        @else
            No payment is due for this order.
        @endif
    </p>

    <p style="margin:0;color:#6b6b6b;font-size:13px;">
        If this is a surprise, reply to this email and we will look into it.
    </p>
</x-mail.layout>
