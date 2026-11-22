<x-admin.layout title="New collection">
    {{-- Members hang off the collection, so there is nowhere to keep them
         before it has an id: the same reason a product's sizes wait. --}}
    <p class="mb-4 max-w-2xl text-sm text-admin-muted">
        Save this first, then add its products.
    </p>

    @include('admin.collections.form')
</x-admin.layout>
