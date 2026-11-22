@php
    /**
     * One FAQ entry. Rendered by the server for a stored row and by Alpine for
     * one just added, from the same markup: `__INDEX__` is substituted when the
     * blank template is cloned.
     *
     * @var int|string $index
     * @var \App\Models\Faq|null $entry
     * @var bool $blank
     */
    $entry ??= null;
    $blank ??= false;

    $name = fn (string $field) => "entries[{$index}][{$field}]";

    /*
     * Seeded from the submitted tick, not from `false`.
     *
     * The field restores old input, so after a failed save the server renders
     * this box checked — and an Alpine scope started at `false` writes itself
     * into the box on init and unticks it. The count above the buttons is
     * seeded from the same old input, so the two halves of the page then
     * disagree: "saving will delete 1 question", with nothing ticked.
     */
    $removed = filter_var(old("entries.{$index}.remove", false), FILTER_VALIDATE_BOOLEAN);
@endphp

<li
    x-data="{ removed: @js($removed) }"
    x-bind:class="removed ? 'opacity-50' : ''"
    x-on:dragover="over($event, $el)"
    class="rounded-md border border-admin-border p-3"
>
    <div class="flex items-start gap-3">
        {{-- Drag, or the two buttons beside it. The order is editorial, so it
             has to be reachable without a mouse; the buttons move the row
             itself, which keeps the rendered order the only copy of it. --}}
        <div class="flex shrink-0 flex-col items-center gap-1">
            <span
                draggable="true"
                x-on:dragstart="start($event, $el.closest('li'))"
                x-on:dragend="end()"
                class="mt-1 cursor-move select-none text-admin-muted"
                title="Drag to reorder"
                aria-hidden="true"
            >⠿</span>

            {{-- The `link` variant for the reason the collections index uses
                 it on its own Move control: these are text, and the button
                 padding would put a box of whitespace round an arrow. --}}
            <x-admin.button
                variant="link"
                type="button"
                aria-label="Move this question up"
                x-on:click="move($el, -1)"
            >↑</x-admin.button>

            <x-admin.button
                variant="link"
                type="button"
                aria-label="Move this question down"
                x-on:click="move($el, 1)"
            >↓</x-admin.button>
        </div>

        <div class="min-w-0 flex-1 space-y-3">
            <input type="hidden" name="{{ $name('id') }}" value="{{ $entry?->id }}">

            <x-admin.field
                :name="$name('question')"
                label="Question"
                :value="$entry?->question"
                required
                maxlength="255"
            />

            <x-admin.field
                :name="$name('answer')"
                label="Answer"
                type="textarea"
                :value="$entry?->answer"
                required
                rows="3"
            />

            <div class="flex flex-wrap items-center gap-6">
                <x-admin.field
                    :name="$name('is_active')"
                    label="Shown on the storefront"
                    type="checkbox"
                    :value="$entry === null ? true : $entry->is_active"
                />

                <x-admin.field
                    :name="$name('remove')"
                    label="Remove"
                    type="checkbox"
                    x-model="removed"
                    x-on:change="$dispatch('row-removal', { on: $event.target.checked })"
                />
            </div>
        </div>
    </div>
</li>
