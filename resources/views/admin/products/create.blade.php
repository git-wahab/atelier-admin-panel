<x-admin.layout title="New product">
    {{-- Sizes and images are added once the product exists: both hang off it,
         and inventing somewhere to keep them before it has an id would be a
         second, different code path for no gain. --}}
    <p class="mb-4 max-w-2xl text-sm text-admin-muted">
        Save this first, then add its sizes and images.
    </p>

    @include('admin.products.form')
</x-admin.layout>
