<x-admin.layout :title="$collection->name">
    <x-slot:header>
        <div class="min-w-0">
            <h1 class="truncate text-xl font-semibold tracking-tight">{{ $collection->name }}</h1>
            <p class="text-sm text-admin-muted">{{ $collection->slug }}</p>
        </div>
    </x-slot:header>

    <div class="space-y-6">
        @include('admin.collections.form')

        @include('admin.collections.members')
    </div>
</x-admin.layout>
