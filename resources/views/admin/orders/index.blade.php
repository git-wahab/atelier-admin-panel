<x-admin.layout title="Orders">
    <x-slot:header>
        <div class="flex min-w-0 items-baseline gap-3">
            <h1 class="text-xl font-semibold tracking-tight">Orders</h1>
            <span class="text-sm text-admin-muted">{{ $orders->total() }} shown</span>
        </div>
    </x-slot:header>

    {{--
        The screen opens on awaiting payment rather than on everything ever
        sold: that is the queue that needs work, and a list led by orders
        settled months ago buries it. Said out loud, because a filtered view
        nobody applied is otherwise indistinguishable from an empty shop.
    --}}
    @if ($isDefaultView)
        <p class="mb-4 text-sm text-admin-muted">
            Awaiting payment — the queue that needs work. Change the status filter to see the rest.
        </p>
    @endif

    <x-admin.filters class="mb-4">
        <x-admin.field
            name="q"
            label="Search"
            :value="$filters['q'] ?? null"
            placeholder="Order number or email"
        />

        <x-admin.field
            name="status"
            label="Status"
            type="select"
            :value="$filters['status'] ?? null"
            :options="$statuses"
        />

        <x-admin.field
            name="from"
            label="Placed from"
            type="date"
            :value="$filters['from'] ?? null"
        />

        <x-admin.field
            name="to"
            label="Placed to"
            type="date"
            :value="$filters['to'] ?? null"
        />
    </x-admin.filters>

    @if ($orders->isEmpty())
        <x-admin.empty-state
            :message="$isDefaultView
                ? 'Nothing is awaiting payment. Change the status filter to see settled orders.'
                : 'No order matches these filters.'"
        />
    @else
        <x-admin.table caption="Orders">
            <x-slot:head>
                <th scope="col" class="px-4 py-2 font-medium">Number</th>
                <th scope="col" class="px-4 py-2 font-medium">Placed</th>
                <th scope="col" class="px-4 py-2 font-medium">Customer</th>
                <th scope="col" class="px-4 py-2 font-medium">Email</th>
                <th scope="col" class="px-4 py-2 font-medium">Items</th>
                <th scope="col" class="px-4 py-2 font-medium">Total</th>
                <th scope="col" class="px-4 py-2 font-medium">Status</th>
            </x-slot:head>

            @foreach ($orders as $order)
                <tr>
                    <th scope="row" class="whitespace-nowrap px-4 py-2 font-normal tabular-nums">
                        <x-admin.button variant="link" :href="route('admin.orders.show', $order)">
                            {{ $order->order_number }}
                        </x-admin.button>
                    </th>

                    <td class="whitespace-nowrap px-4 py-2 text-admin-muted">
                        <time datetime="{{ $order->created_at->toIso8601String() }}">
                            {{ $order->created_at->format('j M Y') }}
                        </time>
                    </td>

                    <td class="px-4 py-2">{{ $order->fullName() }}</td>

                    <td class="px-4 py-2">
                        {{-- A mailto, because answering a customer is the next
                             thing staff do from this row. --}}
                        <x-admin.button variant="link" :href="'mailto:'.$order->email">
                            {{ $order->email }}
                        </x-admin.button>
                    </td>

                    <td class="px-4 py-2 tabular-nums">{{ (int) $order->item_count }}</td>

                    <td class="px-4 py-2">
                        <x-admin.money :minor="$order->total_minor" />
                    </td>

                    <td class="px-4 py-2">
                        <x-admin.badge :variant="$order->status->badgeVariant()">
                            {{ $order->status->label() }}
                        </x-admin.badge>
                    </td>
                </tr>
            @endforeach
        </x-admin.table>

        <x-admin.pagination :paginator="$orders" />
    @endif
</x-admin.layout>
