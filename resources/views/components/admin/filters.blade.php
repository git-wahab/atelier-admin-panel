@props(['action' => null])

{{--
    A GET form, so every filter lands in the query string and a filtered view is
    a URL somebody can send a colleague. per_page is deliberately absent: one
    cache shape per page, not one per visitor's preference.
--}}
<x-admin.card {{ $attributes }}>
    <form method="GET" action="{{ $action ?? url()->current() }}" class="flex flex-wrap items-end gap-4">
        {{ $slot }}

        <div class="flex items-center gap-2">
            <x-admin.button type="submit">Apply</x-admin.button>

            @if (request()->query())
                <x-admin.button variant="quiet" :href="url()->current()">Clear</x-admin.button>
            @endif
        </div>
    </form>
</x-admin.card>
