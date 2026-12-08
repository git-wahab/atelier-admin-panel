@php
    use App\Enums\OrderStatus;
    use App\Models\Order;
@endphp

<x-admin.layout title="Order confirmation" bare>
    <x-admin.card padding="lg">
        <p class="mb-2 text-sm text-admin-muted">{{ $orderNumber }}</p>
        @if ($status === OrderStatus::AwaitingConfirmation)
            <h1 class="text-xl font-semibold tracking-tight">Confirm your order</h1>
            <p class="mt-2 text-sm">{{ Order::CASH_ON_DELIVERY_INSTRUCTIONS }}</p>
            <form method="POST" action="{{ $confirmationUrl }}" class="mt-6">
                @csrf
                <x-admin.button type="submit" full>Confirm order</x-admin.button>
            </form>
        @elseif ($status->isOpen() || $status === OrderStatus::Delivered)
            <h1 class="text-xl font-semibold tracking-tight">Order confirmed</h1>
            <p class="mt-2 text-sm">Order status: {{ $status->label() }}</p>
        @else
            <h1 class="text-xl font-semibold tracking-tight">Order {{ Str::lower($status->label()) }}</h1>
            <p class="mt-2 text-sm">Reply to your order email if you have any questions.</p>
        @endif
    </x-admin.card>
</x-admin.layout>
