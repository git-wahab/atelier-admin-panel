@props([
    'variant' => 'primary',
    'type' => 'button',
    'href' => null,
    'full' => false,
])

@php
    /*
     * Each tone pairs a background with the foreground meant to sit on it, so
     * neither can be changed without the other. Every variant carries a visible
     * focus ring: a keyboard user has nothing else to go on.
     *
     * `type` defaults to "button": submitting a form is something a caller asks
     * for, never something inherited by forgetting. A caller passing `href`
     * gets a link and `type` is not used.
     *
     * Do not pass padding, text size or colour in `class`: a caller's classes
     * are appended, so the pair would both apply and the winner would be
     * whichever Tailwind wrote later. Use `variant` and `full`.
     *
     * `cursor-pointer` is written here because Tailwind 4 stopped setting it:
     * its reset gives a button the arrow cursor, so without this the panel's
     * links point and its buttons do not, on every screen at once.
     */
    $tones = [
        'primary' => 'bg-admin-action text-admin-on-action hover:bg-admin-action-hover focus-visible:ring-admin-action/40',
        'danger' => 'bg-admin-danger text-admin-on-action hover:opacity-90 focus-visible:ring-admin-danger/40',
        'quiet' => 'text-admin-ink hover:bg-admin-surface focus-visible:ring-admin-link/40',
        'link' => 'text-admin-link hover:underline focus-visible:ring-admin-link/40',
        'link-danger' => 'text-admin-danger hover:underline focus-visible:ring-admin-danger/40',
    ];

    // The link variants are text, not controls: the button padding would put a
    // stray box of whitespace around them.
    $isLink = in_array($variant, ['link', 'link-danger'], strict: true);

    $classes = [
        'inline-flex cursor-pointer items-center justify-center text-sm font-medium',
        'rounded-md px-4 py-2' => ! $isLink,
        'rounded-sm' => $isLink,
        'focus:outline-none focus-visible:ring-2',
        $tones[$variant] ?? $tones['primary'],
        'w-full' => $full,
    ];
@endphp

@if ($href !== null)
    {{-- Going somewhere is a link, however it is styled; only doing something
         is a button. The element follows the meaning, not the appearance. --}}
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
