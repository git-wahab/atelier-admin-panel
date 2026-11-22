@props(['caption' => null])

{{--
    A real table: header cells carry scope, so a row reads as a row.

    The edge comes from the card, and caller attributes merge onto it rather
    than onto the inner <table>: the card is this component's visual edge, so a
    caller's `mt-3` has to sit outside the border rather than inside it.
--}}
<x-admin.card padding="none" {{ $attributes->class('overflow-x-auto') }}>
    <table class="w-full border-collapse text-left text-sm">
        @if ($caption)
            <caption class="sr-only">{{ $caption }}</caption>
        @endif

        @isset($head)
            <thead class="border-b border-admin-border bg-admin-surface">
                <tr>{{ $head }}</tr>
            </thead>
        @endisset

        {{-- The body slot is for a caller that needs the tbody element itself,
             such as one holding a drag reference on it. Everything else passes
             rows as the default slot and gets the tbody for free. --}}
        @isset($body)
            {{ $body }}
        @else
            <tbody class="divide-y divide-admin-border">{{ $slot }}</tbody>
        @endisset
    </table>
</x-admin.card>
