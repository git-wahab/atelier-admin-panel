@props(['title' => null, 'preheader' => null])

@php
    $brand = \App\Models\Setting::value('brand_name', config('app.name'));
    $contact = \App\Support\ShopMailAddresses::replyTo();

    /*
     * Every style is inline. A <style> block is stripped by several clients
     * and by every "forward as plain text" path, and a confirmation that
     * renders unstyled must still be readable — which is why the markup is
     * ordinary tables and paragraphs rather than a layout that only works
     * once the CSS lands.
     *
     * No webfont either: the admin panel's typeface cannot be relied on in a
     * mail client, and a missing one falls back somewhere unpredictable.
     */
    $page = 'margin:0;padding:24px 12px;background:#f6f6f4;'
        .'font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Helvetica,Arial,sans-serif;'
        .'color:#141414;line-height:1.5;';
    $card = 'max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e6e4e0;'
        .'border-radius:8px;padding:28px 24px;';
    $muted = 'color:#6b6b6b;font-size:13px;';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? $brand }}</title>
</head>
<body style="{{ $page }}">

{{-- The line a mail client shows beside the subject in the inbox list. Hidden
     in the message itself, so it is not said twice. --}}
@isset($preheader)
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;">{{ $preheader }}</div>
@endisset

<div style="{{ $card }}">
    <p style="margin:0 0 20px;font-size:15px;font-weight:600;letter-spacing:-0.01em;">{{ $brand }}</p>

    {{ $slot }}
</div>

<div style="max-width:560px;margin:16px auto 0;{{ $muted }}text-align:center;">
    <p style="margin:0;">
        {{ $brand }}@if ($contact) · <a href="mailto:{{ $contact }}" style="color:#6b6b6b;">{{ $contact }}</a>@endif
    </p>
</div>

</body>
</html>
