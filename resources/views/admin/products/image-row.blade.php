@php
    use Illuminate\Support\Facades\Storage;

    /**
     * One stored image: its description and its order.
     *
     * @var \App\Models\ProductImage $image
     * @var int $index
     */
    $field = "images[{$image->getKey()}]";
    $wasRemoved = filter_var(old("images.{$image->getKey()}.remove", false), FILTER_VALIDATE_BOOLEAN);
@endphp

{{-- Seeded from the submission, for the reason variant-row.blade.php states:
     x-model writes the component's value into the element on init. --}}
<li
    x-data="{ removed: @js($wasRemoved) }"
    x-bind:class="removed ? 'opacity-50' : ''"
    x-on:dragover="over($event, $el)"
    class="flex flex-wrap items-start gap-4 rounded-md border border-admin-border p-3"
>
    {{-- The handle carries the drag, not the whole row: a row that is itself
         draggable fights the text selection in its own fields. --}}
    <span
        draggable="true"
        x-on:dragstart="start($event, $el.closest('li'))"
        x-on:dragend="end()"
        class="shrink-0 cursor-move select-none pt-2 text-admin-muted"
        title="Drag to reorder"
        aria-hidden="true"
    >⠿</span>

    <img
        src="{{ Storage::url($image->path) }}"
        alt=""
        width="{{ $image->width }}"
        height="{{ $image->height }}"
        class="h-28 w-24 shrink-0 rounded-md border border-admin-border object-cover"
    >

    {{-- `basis-64` is what makes the row wrap instead of crushing: with
         `min-w-0` and no basis this column shrinks towards nothing on a narrow
         screen, one word to a line, rather than moving under the photograph. --}}
    <div class="min-w-0 flex-1 basis-64 space-y-3">
        <x-admin.field
            :name="$field.'[alt]'"
            label="Description"
            :value="$image->alt"
            required
            maxlength="255"
            help="Read out in place of the picture, so it describes what is in it."
        />
    </div>

    <div class="w-24 shrink-0 space-y-3">
        {{-- Typed as well as dragged: a drag rewrites this field, and the field
             is how the order is reachable without a mouse. --}}
        <x-admin.field
            :name="$field.'[position]'"
            label="Order"
            type="number"
            :value="$index"
            required
            min="0"
            max="32767"
            data-position="1"
            class="tabular-nums"
        />

        <x-admin.field
            :name="$field.'[remove]'"
            label="Remove"
            type="checkbox"
            :value="false"
            x-model="removed"
            x-on:change="$dispatch('row-removal', { on: $event.target.checked })"
        />
    </div>
</li>
