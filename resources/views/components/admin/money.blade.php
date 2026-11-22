@props(['minor' => 0])

{{--
    Integer minor units in, formatted once here. The division by 100 happens at
    this boundary and nowhere else, so no float reaches a stored total.
--}}
<span {{ $attributes->merge(['class' => 'tabular-nums']) }}>{{ \App\Support\Money::format($minor) }}</span>
