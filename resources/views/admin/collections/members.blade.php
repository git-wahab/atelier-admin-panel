@php
    /*
     * Membership is edited from both ends — here, and from a product's
     * Placement fieldset — because both are natural depending on what somebody
     * sat down to do.
     *
     * The order, though, belongs to this screen alone: `position` is a rank
     * within one collection, and a set of checkboxes on a product has no order
     * to express. Saving a product adds and removes members and leaves every
     * place untouched.
     */
    $stored = $collection->products;

    $label = fn ($product) => $product->number.' — '.$product->name;

    /*
     * After a failed save the rows come from old input rather than the
     * database, so a product picked on screen but never saved is still there
     * rather than quietly dropped — the same reason the sizes table seeds
     * itself from the submission.
     */
    $submitted = old('members');

    $known = $stored->concat($available)->keyBy('id');

    $rows = $submitted === null
        ? $stored->map(fn ($product, $index) => [
            'index' => $index,
            'id' => $product->id,
            'label' => $label($product),
            'position' => $index,
        ])->all()
        : array_map(fn ($row, $index) => [
            'index' => $index,
            'id' => $row['id'] ?? '',
            'label' => ($product = $known->get((int) ($row['id'] ?? 0)))
                ? $label($product)
                : 'Product '.($row['id'] ?? '?'),
            'position' => $row['position'] ?? 0,
        ], $submitted, array_keys($submitted));

    /*
     * Rows already ticked when the page loaded — after a failed save the ticks
     * come back with the rest of the submission, and the warning has to count
     * them without a change event ever firing.
     */
    $ticked = collect(old('members', []))
        ->filter(fn ($row) => filter_var($row['remove'] ?? false, FILTER_VALIDATE_BOOLEAN))
        ->count();

    // Only what is not already on screen: a product brought back by a failed
    // save is a row, so offering it again would add it twice.
    $onScreen = array_map(fn ($row) => (int) $row['id'], $rows);

    $picker = $available
        ->reject(fn ($product) => in_array($product->id, $onScreen, strict: true))
        ->map(fn ($product) => ['id' => $product->id, 'label' => $label($product)])
        ->values();
@endphp

{{--
    `min-w-0` is load-bearing, for the reason the sizes table states: a
    fieldset's min-inline-size is min-content, so it refuses to shrink below
    the widest member row. A long product name then held the whole page open
    at phone width and the page scrolled sideways instead of the name
    truncating inside its own column.
--}}
<fieldset
    class="min-w-0"
    x-data="collectionMembers(@js($picker), {{ count($rows) }}, {{ $ticked }}, @js((string) old('member_filter')))"
    x-on:row-removal="countRemoval($event)"
>
    <legend class="text-base font-semibold tracking-tight">Products</legend>
    <p class="mt-1 text-sm text-admin-muted">
        The order here is this collection’s own: a product sits in several collections
        and holds a different place in each. Removing one drops it from this grouping
        and nothing else.
    </p>

    <form method="POST" action="{{ route('admin.collections.members', $collection) }}" class="mt-3 space-y-4">
        @csrf
        @method('PUT')

        <x-admin.card class="space-y-4">
            <ul class="space-y-3" x-ref="rows">
                @foreach ($rows as $row)
                    @include('admin.collections.member-row', $row)
                @endforeach

                @if ($rows === [])
                    <li data-empty="1">
                        <x-admin.empty-state
                            :boxed="false"
                            message="No products in this collection yet."
                        />
                    </li>
                @endif
            </ul>

            <template x-ref="blank">
                @include('admin.collections.member-row', [
                    'index' => '__INDEX__',
                    'id' => '__ID__',
                    'label' => '',
                    'position' => 0,
                ])
            </template>

            <div class="space-y-3 border-t border-admin-border pt-4">
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-admin.field
                        name="member_filter"
                        label="Find a product"
                        type="search"
                        x-model="filter"
                        placeholder="Number or name"
                        help="Narrows the list below."
                    />

                    {{-- Through the field's slot, so the label is tied to the
                         control by the one piece that knows how. The options
                         are built by Alpine from what the filter leaves, which
                         is the kind the component has no type for. --}}
                    <x-admin.field name="member_pick" label="Add to this collection">
                        <div class="flex items-end gap-2">
                            <select
                                id="member_pick"
                                x-model="chosen"
                                class="block w-full rounded-md border border-admin-border px-3 py-2 text-sm
                                       focus:border-admin-link focus:outline-none focus:ring-2 focus:ring-admin-link/30"
                            >
                                <option value="">Choose a product</option>
                                <template x-for="product in matches" :key="product.id">
                                    <option :value="product.id" x-text="product.label"></option>
                                </template>
                            </select>

                            <x-admin.button variant="quiet" x-on:click="add()">Add</x-admin.button>
                        </div>

                        <p class="text-xs text-admin-muted" x-show="matches.length === 0" x-cloak>
                            Nothing matches, or every product is already a member.
                        </p>
                    </x-admin.field>
                </div>
            </div>
        </x-admin.card>

        {{-- Said plainly, and without a warning about data nobody loses:
             a removal drops a pivot row and leaves the product alone. --}}
        <p x-show="removals > 0" x-cloak class="text-sm text-admin-muted">
            Saving will take <span x-text="removals"></span>
            <span x-text="removals === 1 ? 'product' : 'products'"></span>
            out of this collection.
            <span x-text="removals === 1 ? 'It stays' : 'They stay'"></span>
            in the catalogue and in any other collection.
        </p>

        <x-admin.button type="submit">Save products</x-admin.button>
    </form>
</fieldset>
