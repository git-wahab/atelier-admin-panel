@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'required' => false,
    'help' => null,
    'id' => null,
    'hideLabel' => false,
    'options' => [],
    'placeholder' => null,
    'rows' => 4,
])

@php
    $id ??= str_replace(['.', '[', ']'], ['_', '_', ''], $name);

    /*
     * Old input and the error bag are both keyed by dot path, while a form name
     * that nests has to be written with brackets. A field named
     * `variants[0][size]` therefore has to look its error up under
     * `variants.0.size`, or a repeating row silently loses both.
     */
    $path = trim(str_replace(['[', ']'], ['.', ''], $name), '.');

    // Resolved defensively: the error bag is shared by middleware during a
    // request, and is simply absent when the component is rendered on its own.
    $error = ($errors ?? new \Illuminate\Support\ViewErrorBag)->first($path);

    $describedBy = array_filter([
        $help ? $id.'_help' : null,
        $error ? $id.'_error' : null,
    ]);

    // A password is never echoed back into the markup. Laravel's flashing
    // already excludes it; this makes that independent of the configuration.
    $current = $type === 'password' ? null : old($path, $value);

    /*
     * The wiring every control gets, whichever kind it is. Built once here so a
     * select and a textarea are tied to their label and their error exactly as
     * an input is — rendering either used to mean using the slot, which
     * silently dropped all of this.
     */
    $wiring = array_filter([
        'id' => $id,
        'name' => $name,
        'aria-describedby' => $describedBy === [] ? null : implode(' ', $describedBy),
        'aria-invalid' => $error ? 'true' : null,
    ]);

    /*
     * Only one border class is emitted, never both: with `border-admin-border`
     * and `border-admin-danger` on the same element the winner would be
     * whichever Tailwind happened to write later, so an invalid field might
     * show no error border at all.
     */
    $controlClasses = 'block w-full rounded-md border px-3 py-2 text-sm '
        .'focus:outline-none focus:ring-2 focus:ring-admin-link/30 '
        .($error ? 'border-admin-danger focus:border-admin-danger' : 'border-admin-border focus:border-admin-link');
@endphp

{{--
    Caller attributes go on the control, not on the wrapper: what a caller
    passes a field is almost always for the control itself — `autocomplete`,
    `inputmode`, `step`, `min`, `autofocus`. Merged onto the wrapper they would
    land on a <div>, where a browser and a password manager never see them. A
    caller wanting outer spacing wraps the field.
--}}
<div class="space-y-1">
    @if ($type === 'checkbox')
        <div class="flex items-center gap-2">
            {{-- An unchecked box posts nothing, so the false value is sent
                 first and the checkbox overwrites it when ticked. --}}
            <input type="hidden" name="{{ $name }}" value="0">

            <input
                {{ $attributes->merge([
                    'class' => 'rounded border-admin-border text-admin-action focus:ring-2 focus:ring-admin-link/30',
                ]) }}
                @foreach ($wiring as $attribute => $attributeValue) {{ $attribute }}="{{ $attributeValue }}" @endforeach
                type="checkbox"
                value="1"
                @checked($current)
                @if ($required) required @endif
            >

            <label for="{{ $id }}" class="{{ $hideLabel ? 'sr-only' : 'text-sm text-admin-ink' }}">
                {{ $label }}
                @if ($required)
                    <span class="text-admin-danger" aria-hidden="true">*</span>
                @endif
            </label>
        </div>
    @else
        <label for="{{ $id }}" class="{{ $hideLabel ? 'sr-only' : 'block text-sm font-medium text-admin-ink' }}">
            {{ $label }}
            @if ($required)
                <span class="text-admin-danger" aria-hidden="true">*</span>
            @endif
        </label>

        @if ($type === 'select')
            <select
                {{ $attributes->merge(['class' => $controlClasses]) }}
                @foreach ($wiring as $attribute => $attributeValue) {{ $attribute }}="{{ $attributeValue }}" @endforeach
                @if ($required) required @endif
            >
                @if ($placeholder !== null)
                    <option value="">{{ $placeholder }}</option>
                @endif

                @foreach ($options as $optionValue => $optionLabel)
                    <option value="{{ $optionValue }}" @selected((string) $current === (string) $optionValue)>
                        {{ $optionLabel }}
                    </option>
                @endforeach
            </select>
        @elseif ($type === 'textarea')
            <textarea
                {{ $attributes->merge(['class' => $controlClasses]) }}
                @foreach ($wiring as $attribute => $attributeValue) {{ $attribute }}="{{ $attributeValue }}" @endforeach
                rows="{{ $rows }}"
                @if ($placeholder !== null) placeholder="{{ $placeholder }}" @endif
                @if ($required) required @endif
            >{{ $current }}</textarea>
        @elseif ($slot->isNotEmpty())
            {{--
                The escape hatch, for a control none of the kinds above covers.
                A caller using it owns the wiring: the control must carry the
                same id as the label's `for`, or the label points at nothing.
                Reach for type="select" or type="textarea" first — those wire
                themselves.
            --}}
            {{ $slot }}
        @else
            <input
                {{ $attributes->merge(['class' => $controlClasses]) }}
                @foreach ($wiring as $attribute => $attributeValue) {{ $attribute }}="{{ $attributeValue }}" @endforeach
                type="{{ $type }}"
                value="{{ $current }}"
                @if ($placeholder !== null) placeholder="{{ $placeholder }}" @endif
                @if ($required) required @endif
            >
        @endif
    @endif

    @if ($help)
        <p id="{{ $id }}_help" class="text-xs text-admin-muted">{{ $help }}</p>
    @endif

    @if ($error)
        <p id="{{ $id }}_error" class="text-xs text-admin-danger">{{ $error }}</p>
    @endif
</div>
