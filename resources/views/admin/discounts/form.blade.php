@php
    $saved = $discount->exists;
    $symbol = \App\Support\Money::symbol();

    /*
     * The column holds one integer whichever type a code is, so what goes in
     * the box depends on the type: a percentage is the number itself, a fixed
     * amount is money and has to come back out as a decimal.
     */
    $typed = old('type', $discount->type?->value ?? \App\Enums\DiscountType::Percent->value);

    $storedValue = match (true) {
        ! $saved => null,
        $discount->type === \App\Enums\DiscountType::Percent => $discount->value,
        default => \App\Support\Money::toDecimal($discount->value),
    };

    $local = fn (?\Illuminate\Support\Carbon $at) => $at?->format('Y-m-d\TH:i');
@endphp

<form
    id="discount_form"
    method="POST"
    action="{{ $saved ? route('admin.discounts.update', $discount) : route('admin.discounts.store') }}"
    class="space-y-6"
    x-data="{
        type: @js($typed),
        value: @js((string) old('value', $storedValue)),
        symbol: @js($symbol),
        get reads() {
            if (this.value === '' || Number(this.value) <= 0) { return null }

            return this.type === 'percent'
                ? Number(this.value) + '% off'
                : this.symbol + Number(this.value).toFixed(2) + ' off'
        },
    }"
>
    @csrf
    @if ($saved)
        @method('PUT')
    @endif

    <fieldset>
        <legend class="text-base font-semibold tracking-tight">The code</legend>
        <p class="mt-1 text-sm text-admin-muted">What a customer types, and what it is worth.</p>

        <x-admin.card class="mt-3 space-y-4">
            <x-admin.field
                name="code"
                label="Code"
                :value="$discount->code"
                required
                maxlength="40"
                class="uppercase"
                help="Stored in capitals, and matched without regard to case."
            />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.field
                    name="type"
                    label="Type"
                    type="select"
                    :value="$typed"
                    :options="$types"
                    required
                    x-model="type"
                />

                <x-admin.field
                    name="value"
                    label="Value"
                    type="number"
                    :value="$storedValue"
                    required
                    x-model="value"
                    x-bind:step="type === 'percent' ? '1' : '0.01'"
                    x-bind:min="type === 'percent' ? '1' : '0.01'"
                    x-bind:max="type === 'percent' ? '100' : '999999.99'"
                    help="A whole number of percent, or an amount. The type decides which."
                />
            </div>

            {{-- The same live reading the name forms give: one number that
                 means two different things is worth showing back. --}}
            <div class="rounded-md border border-admin-border bg-admin-surface p-4">
                <p class="text-xs font-medium text-admin-muted">This code takes</p>
                <p class="mt-1 text-xl tracking-tight" x-text="reads ?? '—'"></p>
                <p class="mt-2 text-xs text-admin-muted" x-show="type === 'fixed'" x-cloak>
                    A fixed amount never takes an order below nothing: it is capped at the subtotal.
                </p>
            </div>
        </x-admin.card>
    </fieldset>

    <fieldset>
        <legend class="text-base font-semibold tracking-tight">When it works</legend>
        <p class="mt-1 text-sm text-admin-muted">Leave a field empty for no limit of that kind.</p>

        <x-admin.card class="mt-3 space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.field
                    name="min_subtotal"
                    label="Minimum subtotal"
                    type="number"
                    :value="\App\Support\Money::toDecimal($discount->min_subtotal_minor)"
                    step="0.01"
                    min="0"
                    :help="'In '.$symbol.'. The subtotal before shipping and tax.'"
                />

                <x-admin.field
                    name="max_redemptions"
                    label="Redemption limit"
                    type="number"
                    :value="$discount->max_redemptions"
                    min="1"
                    help="How many orders may use it in all. Empty means no limit."
                />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.field
                    name="starts_at"
                    label="Starts at"
                    type="datetime-local"
                    :value="$local($discount->starts_at)"
                    help="Empty means it works from now."
                />

                <x-admin.field
                    name="ends_at"
                    label="Ends at"
                    type="datetime-local"
                    :value="$local($discount->ends_at)"
                    help="Empty means it never expires."
                />
            </div>

            <x-admin.field
                name="is_active"
                label="Active"
                type="checkbox"
                :value="old('is_active', $discount->is_active ?? true)"
                help="Inactive refuses the code at checkout without deleting it."
            />
        </x-admin.card>
    </fieldset>

    @if ($saved)
        <fieldset>
            <legend class="text-base font-semibold tracking-tight">Redemptions</legend>
            <p class="mt-1 text-sm text-admin-muted">
                Counted by the order that used it, so there is nothing to edit here.
                A figure typed by hand would stop matching the orders it claims to count.
            </p>

            <x-admin.card class="mt-3">
                <p class="text-sm">
                    <span class="text-2xl font-semibold tabular-nums">{{ $discount->times_redeemed }}</span>
                    {{-- No state badge here: the header already carries one
                         for this record, and the panel badges a record's state
                         once per screen. --}}
                    <span class="text-admin-muted">
                        of {{ $discount->max_redemptions ?? 'unlimited' }}
                    </span>
                </p>
            </x-admin.card>
        </fieldset>
    @endif
</form>

    {{--
        The action row sits OUTSIDE the form, and the submit reaches back into
        it by id: the confirm dialog renders a form of its own, and nested
        inside this one the parser would hand its @method('DELETE') to this
        form instead.
    --}}
<div class="mt-6 flex flex-wrap items-center justify-between gap-3">
    <x-admin.button type="submit" form="discount_form">
        {{ $saved ? 'Save changes' : 'Create code' }}
    </x-admin.button>

    @if ($saved)
        <x-admin.confirm
            :action="route('admin.discounts.destroy', $discount)"
            trigger="Delete this code"
            :title="'Delete “'.$discount->code.'”?'"
            message="A code that has never been used leaves nothing behind. One that has been used cannot be deleted at all: the orders point at it."
            confirm-label="Delete it"
        />
    @endif
</div>
