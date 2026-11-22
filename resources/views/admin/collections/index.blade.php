<x-admin.layout title="Collections">
    <x-slot:header>
        <div class="flex min-w-0 items-baseline gap-3">
            <h1 class="text-xl font-semibold tracking-tight">Collections</h1>
            <span class="text-sm text-admin-muted">{{ $collections->count() }} in all</span>
        </div>
    </x-slot:header>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-admin-muted">
            Drag to set the order they appear in. A short list, so it is not paginated.
        </p>

        <x-admin.button :href="route('admin.collections.create')">New collection</x-admin.button>
    </div>

    <div x-data="collectionsScreen()">
        <form method="POST" action="{{ route('admin.collections.order') }}" x-ref="orderForm" class="mb-3">
            @csrf
            <div x-show="moved" x-cloak class="flex flex-wrap items-center gap-3">
                <p class="text-sm text-admin-muted">The order has changed but is not saved.</p>
                <x-admin.button type="button" x-on:click="saveOrder()">Save order</x-admin.button>
            </div>
        </form>

        <x-admin.table caption="Every collection">
            <x-slot:head>
                <th scope="col" class="px-4 py-2 font-medium">Name</th>
                <th scope="col" class="px-4 py-2 font-medium">Slug</th>
                <th scope="col" class="px-4 py-2 font-medium">Products</th>
                <th scope="col" class="px-4 py-2 font-medium">Status</th>
                <th scope="col" class="px-4 py-2 font-medium">Position</th>
            </x-slot:head>

            <x-slot:body>
                <tbody x-ref="rows" class="divide-y divide-admin-border">
                    @forelse ($collections as $collection)
                        <tr
                            data-id="{{ $collection->id }}"
                            draggable="true"
                            class="cursor-move"
                            x-on:dragstart="start($event, $el)"
                            x-on:dragover="over($event, $el)"
                            x-on:dragend="end()"
                        >
                            <th scope="row" class="px-4 py-2 font-normal">
                                <x-admin.button variant="link" :href="route('admin.collections.edit', $collection)">
                                    {{ $collection->name }}
                                </x-admin.button>
                            </th>

                            <td class="px-4 py-2 text-admin-muted">{{ $collection->slug }}</td>

                            <td class="px-4 py-2 tabular-nums">{{ $collection->products_count }}</td>

                            <td class="px-4 py-2">
                                <div class="flex flex-wrap items-center gap-1">
                                    @if (! $collection->is_active)
                                        <x-admin.badge variant="neutral">Inactive</x-admin.badge>
                                    @elseif ($collection->published_at === null)
                                        <x-admin.badge variant="warning">Unpublished</x-admin.badge>
                                    @elseif ($collection->published_at->isFuture())
                                        <x-admin.badge variant="warning">
                                            Scheduled {{ $collection->published_at->format('j M') }}
                                        </x-admin.badge>
                                    @else
                                        <x-admin.badge variant="success">Live</x-admin.badge>
                                    @endif
                                </div>
                            </td>

                            <td class="px-4 py-2">
                                {{-- Typed in, for a move longer than a drag. --}}
                                <form
                                    method="POST"
                                    action="{{ route('admin.collections.position', $collection) }}"
                                    class="flex items-center gap-1"
                                >
                                    @csrf
                                    @method('PATCH')
                                    <input
                                        type="number"
                                        name="position"
                                        value="{{ $collection->position }}"
                                        min="0"
                                        max="32767"
                                        aria-label="Position of {{ $collection->name }}"
                                        class="w-20 rounded-md border border-admin-border px-2 py-1 text-sm tabular-nums
                                               focus:border-admin-link focus:outline-none focus:ring-2 focus:ring-admin-link/30"
                                    >
                                    <x-admin.button variant="link" type="submit">Move</x-admin.button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <x-admin.empty-state
                                    :boxed="false"
                                    message="No collections yet. The first one groups products on the storefront."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </x-slot:body>
        </x-admin.table>
    </div>
</x-admin.layout>
