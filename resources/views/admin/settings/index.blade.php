@php
    use App\Enums\SettingCast;
    use App\Models\Setting;
    use App\Support\Money;

    /*
     * The cast chooses the control, as the spec sets out — except that a
     * string holding prose gets a textarea rather than a one-line box. A
     * returns policy typed into an input that shows forty characters at a time
     * is a setting nobody will edit twice.
     */
    $prose = fn (Setting $setting) => $setting->cast === SettingCast::String
        && ($setting->group === 'notes' || $setting->key === 'payment_instructions');

    $control = fn (Setting $setting) => match (true) {
        $setting->cast === SettingCast::Integer => 'number',
        $setting->cast === SettingCast::Boolean => 'checkbox',
        $setting->cast === SettingCast::Json, $prose($setting) => 'textarea',
        default => 'text',
    };

    /* A JSON setting is typed one entry to a line; braces are nobody's job. */
    $shown = function (Setting $setting) {
        $value = $setting->castValue();

        return $setting->cast === SettingCast::Json
            ? implode("\n", (array) $value)
            : $value;
    };

    /*
     * The two keys stored in a unit nobody thinks in. Each gets its own tiny
     * scope and a live reading of the same number; every other field has no
     * scope, so it must not carry the binding either — an `x-model` outside
     * an `x-data` is an undefined reference, and Alpine throws on every one.
     */
    $live = fn (Setting $setting) => in_array(
        $setting->key,
        ['tax_rate_bp', 'shipping_flat_minor'],
        strict: true,
    );

    /*
     * Seeded from the submitted value, not from the stored one.
     *
     * Alpine writes its own value into an `x-model` field when it initialises,
     * so a scope started from the database replaces what the person typed the
     * moment a save comes back with errors — and the reading underneath then
     * agrees with the reverted figure rather than with the message they are
     * reading. The field itself restores old input; this has to match it.
     */
    $seed = fn (Setting $setting) => (string) old('settings.'.$setting->key, $setting->castValue());
@endphp

{{-- No header slot: with nothing to put beside it, the layout writes exactly
     this heading from `title`, and a second copy is a second place the page
     title's type is spelled out. --}}
<x-admin.layout title="Settings">
    <p class="mb-4 max-w-2xl text-sm text-admin-muted">
        Each box shows its key beneath it. That is the name the storefront reads it
        by, so a value you find on a page can be traced back to the field that set it.
    </p>

    <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-6">
        @csrf
        @method('PUT')

        @foreach ($groups as $group => $contents)
            <fieldset>
                <legend class="text-base font-semibold tracking-tight">{{ ucfirst($group) }}</legend>

                @if ($contents['description'])
                    <p class="mt-1 text-sm text-admin-muted">{{ $contents['description'] }}</p>
                @endif

                @if ($group === 'commerce')
                    {{-- Said where it is acted on, not in a note at the top of
                         the screen: these two change what the next customer is
                         charged, the moment this form is saved. --}}
                    <p class="mt-2 max-w-2xl rounded-md bg-admin-warning/10 px-4 py-3 text-sm text-admin-warning">
                        Shipping and tax apply to every new order from the moment you save.
                        An order already placed keeps the figures it was charged.
                    </p>
                @endif

                <x-admin.card class="mt-3 space-y-4">
                    @foreach ($contents['settings'] as $setting)
                        @php $type = $control($setting); @endphp

                        <div
                            class="min-w-0"
                            @if ($live($setting))
                                x-data="{ amount: @js($seed($setting)) }"
                            @endif
                        >
                            <x-admin.field
                                :name="'settings['.$setting->key.']'"
                                :label="$setting->label()"
                                :type="$type"
                                :value="$shown($setting)"
                                :rows="$setting->cast === SettingCast::Json ? 5 : 3"
                                :required="$setting->cast === SettingCast::Integer"
                                :x-model="$live($setting) ? 'amount' : null"
                                :help="match ($setting->key) {
                                    'tax_rate_bp' => 'In basis points, so 8.5% is 850.',
                                    'shipping_flat_minor' => 'In minor units, so '.Money::symbol().'4.50 is 450.',
                                    'default_sizes' => 'One size to a line, in the order the picker shows them.',
                                    'currency_symbol' => 'Put in front of every amount the panel and the storefront print.',
                                    'tracking_url_template' => 'The carrier\'s tracking page, with {number} where the number goes. Leave empty for no link.',
                                    default => null,
                                }"
                            />

                            {{-- The same number as a person reads it. Both keys
                                 are stored in a unit the storefront wants and
                                 nobody thinks in.

                                 `App\Support\Money` owns the conversion
                                 everywhere a stored value is printed; a reading
                                 of a figure still being typed cannot ask the
                                 server, so the rule is mirrored here and
                                 nowhere else. --}}
                            @if ($setting->key === 'tax_rate_bp')
                                <p class="mt-1 text-xs text-admin-muted">
                                    That is <span x-text="(Number(amount || 0) / 100).toFixed(2)"></span>%.
                                </p>
                            @elseif ($setting->key === 'shipping_flat_minor')
                                <p class="mt-1 text-xs text-admin-muted">
                                    That is
                                    {{ Money::symbol() }}<span
                                        x-text="(Number(amount || 0) / 100).toFixed(2)"
                                    ></span> on every order.
                                </p>
                            @endif

                            <p class="mt-1 font-mono text-xs text-admin-muted">{{ $setting->key }}</p>
                        </div>
                    @endforeach
                </x-admin.card>
            </fieldset>
        @endforeach

        <x-admin.button type="submit">Save settings</x-admin.button>
    </form>
</x-admin.layout>
