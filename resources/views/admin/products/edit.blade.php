<x-admin.layout :title="$product->name">
    <x-slot:header>
        <div class="min-w-0">
            <h1 class="truncate text-xl font-semibold tracking-tight">{{ $product->name }}</h1>
            <p class="text-sm text-admin-muted">Design {{ $product->number }} · {{ $product->slug }}</p>
        </div>
    </x-slot:header>

    <div class="space-y-6">
        @include('admin.products.form')

        @include('admin.products.variants')

        @include('admin.products.images')
    </div>
</x-admin.layout>
