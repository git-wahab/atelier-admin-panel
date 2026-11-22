@php
    use App\Enums\StockAdjustmentReason;

    $reasons = StockAdjustmentReason::staffSelectable();
    $stored = $product->variants->sortBy('position')->values();

    /*
     * Each row renders against its stored variant, which supplies the fallback
     * values; old input, where there is any, overrides them field by field
     * inside the field component.
     *
     * After a failed save the row count comes from old input rather than the
     * database, so sizes added on screen but never stored are still there to
     * correct.
     */
    $submitted = old('variants');

    $rows = $submitted === null
        ? $stored->all()
        : array_map(
            fn ($row) => ($row['id'] ?? '') === ''
                ? null
                : $stored->firstWhere('id', (int) $row['id']),
            $submitted,
        );

    $columns = ['Size', 'SKU', 'Price override', 'Reason', 'Stock', 'Note', 'Active', 'Position', 'Remove'];

    /*
     * Rows already ticked when the page loaded — after a failed save the ticks
     * come back with the rest of the submission, and the warning has to count
     * them without a change event ever firing.
     */
    $ticked = collect(old('variants', []))
        ->filter(fn ($row) => filter_var($row['remove'] ?? false, FILTER_VALIDATE_BOOLEAN))
        ->count();

@endphp

{{--
    `min-w-0` is load-bearing. A fieldset's min-inline-size is min-content, so
    it refuses to shrink below the width of the table inside it: without this
    the fieldset grows to the table's full 1200px at phone width and the whole
    page scrolls sideways, instead of the table scrolling within its own card.
--}}
<fieldset
    class="min-w-0"
    x-data="variantRows({{ count($rows) }}, {{ $ticked }})"
    x-on:row-removal="countRemoval($event)"
>
    <legend class="text-base font-semibold tracking-tight">Sizes</legend>
    <p class="mt-1 text-sm text-admin-muted">
        One row per size, saved together. Stock is read-only until a reason is picked:
        every change to a count is recorded against one, with who made it and the
        figures either side.
    </p>

    <form method="POST" action="{{ route('admin.products.variants', $product) }}" class="mt-3 space-y-3">
        @csrf
        @method('PUT')

        <x-admin.table :caption="'Sizes for '.$product->name">
            <x-slot:head>
                @foreach ($columns as $column)
                    <th scope="col" class="px-4 py-2 font-medium whitespace-nowrap">
                        {{ $column }}
                    </th>
                @endforeach
            </x-slot:head>

            <x-slot:body>
                <tbody x-ref="rows" class="divide-y divide-admin-border">
                    @foreach ($rows as $index => $variant)
                        @include('admin.products.variant-row', [
                            'index' => $index,
                            'variant' => $variant,
                            'reasons' => $reasons,
                        ])
                    @endforeach

                    @if ($rows === [])
                        <tr data-empty="1">
                            <td colspan="{{ count($columns) }}">
                                <x-admin.empty-state
                                    :boxed="false"
                                    message="No sizes yet. Generate the standard set, or add them one at a time."
                                />
                            </td>
                        </tr>
                    @endif
                </tbody>
            </x-slot:body>
        </x-admin.table>

        {{-- Cloned by Alpine for each row added. It sits outside the table on
             purpose: a <template> between a <table> and its <tbody> would be
             fostered out of it by the HTML parser. --}}
        <template x-ref="blank">
            @include('admin.products.variant-row', [
                'index' => '__INDEX__',
                'variant' => null,
                'reasons' => $reasons,
            ])
        </template>

        {{--
            Saving is the irreversible step, so it says so before it is taken.
            A size is deleted outright — it has no soft delete — and its stock
            history goes with it.
        --}}
        <p
            x-show="removals > 0"
            x-cloak
            class="rounded-md bg-admin-danger/10 px-4 py-3 text-sm text-admin-danger"
        >
            Saving will delete <span x-text="removals"></span>
            <span x-text="removals === 1 ? 'size' : 'sizes'"></span>
            and the stock history recorded against
            <span x-text="removals === 1 ? 'it' : 'them'"></span>. That cannot be undone.
            Untick a row to keep it.
        </p>

        <div class="flex flex-wrap items-center gap-3">
            <x-admin.button type="submit">Save sizes</x-admin.button>

            <x-admin.button variant="quiet" x-on:click="generateStandard()">
                Generate standard sizes
            </x-admin.button>

            <x-admin.button variant="quiet" x-on:click="add()">
                Add a size
            </x-admin.button>

            <p class="text-xs text-admin-muted">
                Standard is XS, S, M, L and XL. A size already listed is left alone.
            </p>
        </div>
    </form>
</fieldset>
