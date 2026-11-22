@props([
    'message' => 'Nothing here yet.',
    'boxed' => true,
])

{{--
    Carries the same edge as the table it replaces, so a panel with no rows is
    still a panel. Pass :boxed="false" where it sits inside one already, such as
    a table body.

    Caller attributes merge onto that outer edge, the same rule the table
    follows, so a caller's `mt-3` sits outside the border rather than inside it.
--}}
@php
    $body = $slot->isEmpty() ? $message : $slot;
@endphp

@if ($boxed)
    <x-admin.card padding="none" {{ $attributes }}>
        <p class="px-4 py-8 text-center text-sm text-admin-muted">{{ $body }}</p>
    </x-admin.card>
@else
    <p {{ $attributes->class('px-4 py-8 text-center text-sm text-admin-muted') }}>{{ $body }}</p>
@endif
