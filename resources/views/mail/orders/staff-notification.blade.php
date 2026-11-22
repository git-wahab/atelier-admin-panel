<x-mail.layout :title="'New order '.$order->order_number">
    <p style="margin:0 0 16px;font-size:15px;">
        <strong>{{ $order->order_number }}</strong> — {{ \App\Support\Money::format($order->total_minor) }}
        from {{ $order->fullName() }}.
    </p>

    <x-mail.items :order="$order" />

    {{-- A link rather than a copy of the order: the screen has the address,
         the history and the actions, and a second copy here is one that goes
         stale the moment anybody touches it. --}}
    <p style="margin:0 0 16px;">
        <a href="{{ route('admin.orders.show', $order) }}"
           style="display:inline-block;padding:10px 16px;background:#141414;color:#ffffff;
                  border-radius:6px;font-size:14px;text-decoration:none;">
            Open in the panel
        </a>
    </p>

    <p style="margin:0;color:#6b6b6b;font-size:13px;">
        {{ $order->email }} · placed {{ $order->created_at->format('j M Y, H:i') }}
    </p>
</x-mail.layout>
