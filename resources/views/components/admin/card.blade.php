@props(['padding' => 'md'])

@php
    /*
     * One definition of a panel's edge. The dashboard's stat cards, the auth
     * screens, the table, the empty state and the confirm dialog all drew this
     * same box by hand, so a change to it meant finding every copy.
     *
     * Padding is a prop rather than a class the caller merges: two padding
     * utilities on one element would leave the winner to whichever Tailwind
     * happened to write later, which is the trap the field's border fell into.
     *
     * For the same reason, never pass a padding utility in `class` — a caller's
     * classes are appended, not resolved against these. A test pins this.
     */
    $paddings = [
        'none' => '',
        'sm' => 'p-3',
        'md' => 'p-4',
        'lg' => 'p-6',
    ];
@endphp

<div {{ $attributes->class([
    'rounded-lg border border-admin-border bg-admin-panel',
    $paddings[$padding] ?? $paddings['md'],
]) }}>{{ $slot }}</div>
