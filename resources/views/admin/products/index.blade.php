@php
    /*
     * Sort links are written inline rather than extracted: a column header is
     * the only place they appear, and a thirteenth shared component is a
     * question for the user rather than something to assume.
     */
    $sortUrl = fn (string $column) => request()->fullUrlWithQuery([
        'sort' => $column,
        'direction' => $sort === $column && $direction === 'asc' ? 'desc' : 'asc',
        'page' => null,
    ]);
    $sortMark = fn (string $column) => $sort === $column ? ($direction === 'asc' ? ' ↑' : ' ↓') : '';
@endphp

<x-admin.layout title="Products">
    <x-slot:header>
        <div class="flex min-w-0 items-baseline gap-3">
            <h1 class="text-xl font-semibold tracking-tight">Products</h1>
            <span class="text-sm text-admin-muted">{{ $products->total() }} in all</span>
        </div>
    </x-slot:header>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-admin-muted">
            {{ $featuredCount }} of {{ $featuredLimit }} featured on the homepage
        </p>

        <x-admin.button :href="route('admin.products.create')">New product</x-admin.button>
    </div>

    @if (session('featured_conflict'))
        {{--
            Not an error, a question: the homepage holds a fixed number of
            designs, so featuring one more means choosing which stops being
            featured. The alternative is a homepage that quietly grows past the
            layout it was built for, and nobody notices until it looks wrong in
            public.
        --}}
        <x-admin.card class="mb-4 border-admin-warning">
            <h2 class="text-base font-semibold tracking-tight">
                The homepage already holds {{ $featuredLimit }} designs
            </h2>
            <p class="mt-1 text-sm text-admin-muted">
                To feature “{{ $wantedFeature?->name }}”, choose which one makes way.
            </p>

            <ul class="mt-4 divide-y divide-admin-border border-t border-admin-border">
                @foreach ($featuredProducts as $featured)
                    <li class="flex items-center justify-between gap-4 py-2">
                        <span class="text-sm">{{ $featured->name }}</span>

                        <form method="POST" action="{{ route('admin.products.feature', session('featured_conflict')) }}">
                            @csrf
                            <input type="hidden" name="drop" value="{{ $featured->id }}">
                            <x-admin.button variant="quiet" type="submit">Drop this one</x-admin.button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </x-admin.card>
    @endif

    <x-admin.filters class="mb-4">
        <x-admin.field
            name="q"
            label="Search"
            :value="$filters['q'] ?? null"
            placeholder="Name, slug, number or threads"
        />

        <x-admin.field
            name="status"
            label="Status"
            type="select"
            placeholder="Any"
            :value="$filters['status'] ?? null"
            :options="['active' => 'Active', 'inactive' => 'Inactive']"
        />

        <x-admin.field
            name="featured"
            label="Featured"
            type="select"
            placeholder="Any"
            :value="$filters['featured'] ?? null"
            :options="['yes' => 'Featured', 'no' => 'Not featured']"
        />

        <x-admin.field
            name="collection"
            label="Collection"
            type="select"
            placeholder="Any"
            :value="$filters['collection'] ?? null"
            :options="$collections->pluck('name', 'id')->all()"
        />

        <x-admin.field
            name="stock"
            label="Stock"
            type="select"
            placeholder="Any"
            :value="$filters['stock'] ?? null"
            :options="['in' => 'In stock', 'out' => 'Out of stock']"
        />
    </x-admin.filters>

    @if ($products->isEmpty())
        <x-admin.empty-state
            :message="$filters === []
                ? 'No products yet. The first one starts the catalogue.'
                : 'No product matches these filters.'"
        />
    @else
        <div x-data="productsScreen({{ Illuminate\Support\Js::from($products->pluck('id')) }})">
            {{-- Six reversible actions. Delete is deliberately not among them:
                 being able to undo it is what makes applying something to forty
                 rows at once safe to offer. --}}
            <form method="POST" action="{{ route('admin.products.bulk') }}" x-show="selected.length" x-cloak>
                @csrf

                <x-admin.card class="mb-4">
                    <div class="flex flex-wrap items-end gap-4">
                        <p class="py-2 text-sm font-medium">
                            <span x-text="selected.length"></span> selected
                        </p>

                        <template x-for="id in selected" :key="id">
                            <input type="hidden" name="products[]" :value="id">
                        </template>

                        <x-admin.field
                            name="action"
                            label="Action"
                            type="select"
                            :options="[
                                'activate' => 'Activate',
                                'deactivate' => 'Deactivate',
                                'feature' => 'Feature',
                                'unfeature' => 'Remove from featured',
                                'add_to_collection' => 'Add to collection',
                                'remove_from_collection' => 'Remove from collection',
                            ]"
                        />

                        <x-admin.field
                            name="collection"
                            label="Collection"
                            type="select"
                            placeholder="Choose one"
                            :options="$collections->pluck('name', 'id')->all()"
                            help="Used only by the two collection actions."
                        />

                        <x-admin.button type="submit">Apply</x-admin.button>
                    </div>
                </x-admin.card>
            </form>

            @if ($reorderable)
                <form method="POST" action="{{ route('admin.products.order') }}" x-ref="orderForm" class="mb-3">
                    @csrf
                    <div x-show="moved" x-cloak class="flex flex-wrap items-center gap-3">
                        <p class="text-sm text-admin-muted">The order has changed but is not saved.</p>
                        <x-admin.button type="button" x-on:click="saveOrder()">Save order</x-admin.button>
                    </div>
                </form>
            @else
                <p class="mb-3 text-sm text-admin-muted">
                    Dragging is off while a filter or another sort is applied — the place a row
                    would move to has no meaning here. Type the position instead, or
                    <a
                        href="{{ route('admin.products.index') }}"
                        class="rounded-sm text-admin-link hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-admin-link/40"
                    >clear the filters</a>.
                </p>
            @endif

            <x-admin.table caption="Every product in the catalogue">
                <x-slot:head>
                    <th scope="col" class="px-4 py-2">
                        <input
                            type="checkbox"
                            class="rounded border-admin-border text-admin-action focus:ring-2 focus:ring-admin-link/30"
                            aria-label="Select every product on this page"
                            x-on:change="toggleAll($event.target.checked)"
                            :checked="allSelected"
                        >
                    </th>
                    <th scope="col" class="px-4 py-2 font-medium">Image</th>
                    @foreach (['number' => 'Number', 'name' => 'Name'] as $column => $label)
                        <th scope="col" class="px-4 py-2 font-medium">
                            <a
                                href="{{ $sortUrl($column) }}"
                                class="rounded-sm hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-admin-link/40"
                                @if ($sort === $column) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif
                            >{{ $label }}{{ $sortMark($column) }}</a>
                        </th>
                    @endforeach
                    <th scope="col" class="px-4 py-2 font-medium">Fleece</th>
                    <th scope="col" class="px-4 py-2 text-right font-medium">
                        <a
                            href="{{ $sortUrl('price_minor') }}"
                            class="rounded-sm hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-admin-link/40"
                            @if ($sort === 'price_minor') aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif
                        >Price{{ $sortMark('price_minor') }}</a>
                    </th>
                    <th scope="col" class="px-4 py-2 text-right font-medium">Stock</th>
                    <th scope="col" class="px-4 py-2 font-medium">Flags</th>
                    <th scope="col" class="px-4 py-2 font-medium">
                        <a
                            href="{{ $sortUrl('position') }}"
                            class="rounded-sm hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-admin-link/40"
                            @if ($sort === 'position') aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif
                        >Position{{ $sortMark('position') }}</a>
                    </th>
                </x-slot:head>

                <x-slot:body>
                    <tbody
                        class="divide-y divide-admin-border"
                        x-ref="rows"
                        @if ($reorderable) x-on:dragend="endDrag()" @endif
                    >
                        @foreach ($products as $product)
                            <tr
                                data-id="{{ $product->id }}"
                                @class(['cursor-move' => $reorderable])
                                @if ($reorderable)
                                    draggable="true"
                                    x-on:dragstart="startDrag($event, $el)"
                                    x-on:dragover="dragOver($event, $el)"
                                @endif
                            >
                                <td class="px-4 py-2">
                                    <input
                                        type="checkbox"
                                        class="rounded border-admin-border text-admin-action focus:ring-2 focus:ring-admin-link/30"
                                        value="{{ $product->id }}"
                                        x-model.number="selected"
                                        aria-label="Select {{ $product->name }}"
                                    >
                                </td>

                                <td class="px-4 py-2">
                                    @if ($product->hoodieImage)
                                        <img
                                            src="{{ Storage::url($product->hoodieImage->path) }}"
                                            alt=""
                                            width="{{ $product->hoodieImage->width }}"
                                            height="{{ $product->hoodieImage->height }}"
                                            class="h-10 w-auto rounded-sm border border-admin-border"
                                        >
                                    @else
                                        <span class="text-xs text-admin-muted">None</span>
                                    @endif
                                </td>

                                <td class="px-4 py-2 tabular-nums">{{ $product->number }}</td>

                                <th scope="row" class="px-4 py-2 font-normal">
                                    <a
                                        href="{{ route('admin.products.edit', $product) }}"
                                        class="rounded-sm font-medium text-admin-link hover:underline
                                               focus:outline-none focus-visible:ring-2 focus-visible:ring-admin-link/40"
                                    >{{ $product->name }}</a>
                                    <span class="block text-xs text-admin-muted">{{ $product->slug }}</span>
                                </th>

                                <td class="px-4 py-2">{{ $product->fleece }}</td>

                                <td class="px-4 py-2 text-right">
                                    <x-admin.money :minor="$product->price_minor" />
                                </td>

                                <td class="px-4 py-2 text-right tabular-nums">
                                    @if ((int) $product->total_stock === 0)
                                        <x-admin.badge variant="danger">None</x-admin.badge>
                                    @else
                                        {{ $product->total_stock }}
                                    @endif
                                </td>

                                <td class="px-4 py-2">
                                    <div class="flex flex-wrap items-center gap-1">
                                        @if (! $product->is_active)
                                            <x-admin.badge variant="neutral">Inactive</x-admin.badge>
                                        @elseif ($product->published_at === null)
                                            <x-admin.badge variant="warning">Unpublished</x-admin.badge>
                                        @elseif ($product->published_at->isFuture())
                                            <x-admin.badge variant="warning">
                                                Scheduled {{ $product->published_at->format('j M') }}
                                            </x-admin.badge>
                                        @endif

                                        @if ($product->is_featured)
                                            <form method="POST" action="{{ route('admin.products.unfeature', $product) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button
                                                    type="submit"
                                                    class="cursor-pointer rounded-full focus:outline-none focus-visible:ring-2 focus-visible:ring-admin-link/40"
                                                    title="Remove “{{ $product->name }}” from the homepage"
                                                >
                                                    <x-admin.badge variant="success">Featured</x-admin.badge>
                                                </button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('admin.products.feature', $product) }}">
                                                @csrf
                                                <x-admin.button variant="link" type="submit">Feature</x-admin.button>
                                            </form>
                                        @endif
                                    </div>
                                </td>

                                <td class="px-4 py-2">
                                    {{-- Typed in, for a move longer than a drag. --}}
                                    <form
                                        method="POST"
                                        action="{{ route('admin.products.position', $product) }}"
                                        class="flex items-center gap-1"
                                    >
                                        @csrf
                                        @method('PATCH')
                                        <input
                                            type="number"
                                            name="position"
                                            value="{{ $product->position }}"
                                            min="0"
                                            max="32767"
                                            class="w-16 rounded-md border border-admin-border px-2 py-1 text-sm tabular-nums
                                                   focus:border-admin-link focus:outline-none focus:ring-2 focus:ring-admin-link/30"
                                            aria-label="Position of {{ $product->name }}"
                                        >
                                        <x-admin.button variant="link" type="submit">Move</x-admin.button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-slot:body>
            </x-admin.table>
        </div>

        <x-admin.pagination :paginator="$products" />
    @endif
</x-admin.layout>
