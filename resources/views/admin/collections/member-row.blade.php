@php
    /**
     * One member of a collection. Rendered by the server for a stored row and
     * by Alpine for one just picked, from the same markup: `__INDEX__` and
     * `__ID__` are substituted when the blank template is cloned, and the name
     * is written into the element marked `data-name`.
     *
     * @var int|string $index
     * @var int|string $id
     * @var string $label
     * @var int $position
     */
    $field = "members[{$index}]";
@endphp

{{-- Seeded from the submission: x-model writes the component's value into the
     element when it initialises, so a tick would otherwise be lost on a failed
     save. --}}
<li
    x-data="{ removed: @js(filter_var(old("members.{$index}.remove", false), FILTER_VALIDATE_BOOLEAN)) }"
    x-bind:class="removed ? 'opacity-50' : ''"
    x-on:dragover="over($event, $el)"
    class="flex flex-wrap items-center gap-4 rounded-md border border-admin-border p-3"
>
    <span
        draggable="true"
        x-on:dragstart="start($event, $el.closest('li'))"
        x-on:dragend="end()"
        class="shrink-0 cursor-move select-none text-admin-muted"
        title="Drag to reorder"
        aria-hidden="true"
    >⠿</span>

    <input type="hidden" name="{{ $field }}[id]" value="{{ $id }}">

    {{-- `title` because the name is the row's only identification and the
         column clips it: a cut-off name with no way to read it names nothing. --}}
    <span
        class="min-w-0 flex-1 basis-48 truncate text-sm text-admin-ink"
        title="{{ $label }}"
        data-name
    >{{ $label }}</span>

    <div class="w-20 shrink-0">
        {{-- Typed as well as dragged: a drag rewrites this field, and the field
             is how the order is reachable without a mouse. --}}
        <x-admin.field
            :name="$field.'[position]'"
            label="Order"
            type="number"
            :value="$position"
            required
            min="0"
            max="32767"
            data-position="1"
            class="tabular-nums"
        />
    </div>

    <div class="shrink-0">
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
