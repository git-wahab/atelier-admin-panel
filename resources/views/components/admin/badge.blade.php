@props(['variant' => 'neutral'])

@php
    /*
     * Two sets, deliberately apart.
     *
     * The first five are the order states, and nothing else may borrow them:
     * they are the one vocabulary on this panel where a colour means a
     * particular status, and a published collection painted `paid` would give
     * that colour a second meaning on the screen that shows both. They are
     * reached through `OrderStatus::badgeVariant()`, never written by hand —
     * `AdminComponentTest` pins that.
     *
     * The rest say only how much attention a thing wants, so anything may use
     * them: a publish state, a stock level, a flag on a row.
     */
    $tones = [
        'awaiting' => 'bg-status-awaiting/10 text-status-awaiting',
        'paid' => 'bg-status-paid/10 text-status-paid',
        'shipped' => 'bg-status-shipped/10 text-status-shipped',
        'cancelled' => 'bg-status-cancelled/10 text-status-cancelled',
        'refunded' => 'bg-status-refunded/10 text-status-refunded',
        'success' => 'bg-admin-success/10 text-admin-success',
        'danger' => 'bg-admin-danger/10 text-admin-danger',
        'warning' => 'bg-admin-warning/10 text-admin-warning',
        'neutral' => 'bg-admin-muted/10 text-admin-muted',
    ];
@endphp

<span {{ $attributes->merge([
    'class' => 'inline-flex items-center whitespace-nowrap rounded-full px-2 py-1 text-xs font-medium '
        .($tones[$variant] ?? $tones['neutral']),
]) }}>{{ $slot }}</span>
