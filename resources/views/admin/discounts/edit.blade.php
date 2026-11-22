<x-admin.layout :title="$discount->code">
    <x-slot:header>
        <div class="flex min-w-0 items-center gap-3">
            <h1 class="truncate text-xl font-semibold tracking-tight">{{ $discount->code }}</h1>

            <x-admin.badge :variant="$discount->state()->badgeVariant()">
                {{ $discount->state()->label() }}
            </x-admin.badge>
        </div>
    </x-slot:header>

    @include('admin.discounts.form')
</x-admin.layout>
