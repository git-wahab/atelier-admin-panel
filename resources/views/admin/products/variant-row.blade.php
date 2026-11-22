@php
    /**
     * One size. Rendered by the server for a stored row and by Alpine for a new
     * one, from the same markup: `__INDEX__` and `__SIZE__` are substituted when
     * the blank template beside the table is cloned.
     *
     * Widths sit on a wrapper rather than in the field's own class, because a
     * caller's classes are appended to the control's: `w-24` beside the
     * control's `w-full` would leave the winner to the stylesheet's ordering.
     *
     * @var int|string $index
     * @var \App\Models\ProductVariant|null $variant
     * @var array<int, \App\Enums\StockAdjustmentReason> $reasons
     */
    $field = "variants[{$index}]";

    /*
     * What this row carried in the submission being re-rendered, if any. The
     * field component reads old input for the fields it owns; this is for the
     * state Alpine holds, which it cannot see.
     */
    $submitted = old("variants.{$index}", []);
    $submitted = [
        'reason' => $submitted['reason'] ?? '',
        'remove' => filter_var($submitted['remove'] ?? false, FILTER_VALIDATE_BOOLEAN),
    ];

    $price = \App\Support\Money::toDecimal($variant?->price_minor);
@endphp

{{--
    The row's state starts as the server rendered it. Alpine's x-model writes
    the component's value into the element when it initialises, so a row that
    started at `{ reason: '', removed: false }` would throw away the reason the
    person picked and the removal they ticked the moment a save came back with
    an error — leaving the stock box read-only under a message asking for the
    reason that had just been cleared.
--}}
<tr
    x-data="{ reason: @js($submitted['reason'] ?? ''), removed: @js($submitted['remove'] ?? false) }"
    x-bind:class="removed ? 'opacity-50' : ''"
    class="align-top"
>
    {{-- The size names the row, so it is the row's header: a screen reader
         reading any cell here announces which size it belongs to. --}}
    <th scope="row" class="px-4 py-2">
        {{-- Inside the cell, not loose in the row: an input that is a direct
             child of <tr> is invalid, and the parser is entitled to foster it
             out of the table — and so out of the form it has to post with. --}}
        @if ($variant)
            <input type="hidden" name="{{ $field }}[id]" value="{{ $variant->getKey() }}">
        @endif

        <div class="w-20">
            <x-admin.field
                :name="$field.'[size]'"
                label="Size"
                hide-label
                :value="$variant->size ?? '__SIZE__'"
                required
                maxlength="8"
                data-size="1"
                class="uppercase"
            />
        </div>
    </th>

    <td class="px-4 py-2">
        <div class="w-36">
            <x-admin.field
                :name="$field.'[sku]'"
                label="SKU"
                hide-label
                :value="$variant->sku ?? ''"
                maxlength="64"
            />
        </div>
    </td>

    <td class="px-4 py-2">
        <div class="w-28">
            <x-admin.field
                :name="$field.'[price]'"
                label="Price override"
                hide-label
                type="number"
                :value="$price"
                step="0.01"
                min="0"
                :placeholder="\App\Support\Money::symbol().'—'"
                class="tabular-nums"
            />
        </div>
    </td>

    {{--
        Reason stands before stock because that is the order it is filled in:
        the count cannot be typed until a reason for the change is picked, which
        is what makes the audit trail unavoidable rather than optional.
    --}}
    <td class="px-4 py-2">
        <div class="w-36">
            <x-admin.field
                :name="$field.'[reason]'"
                label="Reason for the change"
                hide-label
                type="select"
                placeholder="No change"
                :options="collect($reasons)->mapWithKeys(fn ($reason) => [$reason->value => $reason->label()])->all()"
                x-model="reason"
            />
        </div>
    </td>

    <td class="px-4 py-2">
        <div class="w-24">
            <x-admin.field
                :name="$field.'[stock]'"
                label="Stock"
                hide-label
                type="number"
                :value="$variant->stock ?? 0"
                required
                min="0"
                max="65535"
                x-bind:readonly="! reason"
                x-bind:class="reason ? '' : 'bg-admin-surface text-admin-muted'"
                class="tabular-nums"
            />
        </div>
    </td>

    <td class="px-4 py-2">
        <div class="w-40">
            <x-admin.field
                :name="$field.'[note]'"
                label="Note on the change"
                hide-label
                :value="''"
                maxlength="255"
                x-bind:disabled="! reason"
                placeholder="Optional"
            />
        </div>
    </td>

    <td class="px-4 py-2">
        <x-admin.field
            :name="$field.'[is_active]'"
            label="Active"
            hide-label
            type="checkbox"
            :value="$variant->is_active ?? true"
        />
    </td>

    <td class="px-4 py-2">
        <div class="w-20">
            <x-admin.field
                :name="$field.'[position]'"
                label="Position"
                hide-label
                type="number"
                :value="$variant->position ?? 0"
                required
                min="0"
                max="32767"
                class="tabular-nums"
            />
        </div>
    </td>

    {{--
        Removal is a tick rather than a button that drops the row: it posts with
        the rest of the form, so nothing is lost until the form is saved, and a
        row can be put back by unticking it.
    --}}
    <td class="px-4 py-2">
        <x-admin.field
            :name="$field.'[remove]'"
            label="Remove this size when the form is saved"
            hide-label
            type="checkbox"
            :value="false"
            x-model="removed"
            x-on:change="$dispatch('row-removal', { on: $event.target.checked })"
        />
    </td>
</tr>
