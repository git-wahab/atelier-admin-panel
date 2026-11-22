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
        You have not been charged for this order. If you had already paid, we will refund you.
    </p>

    <p style="margin:0;color:#6b6b6b;font-size:13px;">
        If this is a surprise, reply to this email and we will look into it.
    </p>
</x-mail.layout>
