<x-admin.layout title="Dashboard">
    {{--
        Four counts, each one a thing a person can act on today, and nothing
        that is merely interesting. A figure links to the list it counts, so
        the next click is the work itself.

        Low stock is the exception and stays plain text. It counts sizes under
        the threshold, while the catalogue filters whole products by in or out
        of stock — a link would land on a list whose number disagrees with the
        one that was clicked.
    --}}
    <h2 class="sr-only">Needs attention</h2>

    {{--
        One tone for all four, deliberately. The status colours are defined per
        order state; borrowing `paid` or `awaiting` here would give them a
        second, different meaning on the one screen that shows both.
    --}}
    <dl class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            [
                'label' => 'Awaiting Confirmation',
                'value' => $awaitingConfirmation,
                'href' => route('admin.orders.index', ['status' => \App\Enums\OrderStatus::AwaitingConfirmation->value]),
            ],
            [
                'label' => 'Ready to Delivery',
                'value' => $readyToDelivery,
                'href' => route('admin.orders.index', ['status' => \App\Enums\OrderStatus::ReadyToDelivery->value]),
            ],
            [
                'label' => 'New messages',
                'value' => $newMessages,
                'href' => route('admin.messages.index', [
                    'status' => \App\Enums\ContactMessageStatus::New->value,
                ]),
            ],
            ['label' => 'Low stock sizes', 'value' => $lowStockCount, 'href' => null],
        ] as $count)
            <x-admin.card>
                <dt class="text-sm text-admin-muted">{{ $count['label'] }}</dt>
                <dd class="mt-2 flex items-baseline gap-2">
                    {{-- Written by hand rather than through the button
                         component: the figure's own size is the point here,
                         and that component's classes are not a caller's to
                         override. --}}
                    @if ($count['href'])
                        <a
                            href="{{ $count['href'] }}"
                            class="rounded-sm text-2xl font-semibold tabular-nums text-admin-link hover:underline
                                   focus:outline-none focus-visible:ring-2 focus-visible:ring-admin-link/40"
                        >
                            {{ $count['value'] }}<span class="sr-only"> {{ $count['label'] }}, open the list</span>
                        </a>
                    @else
                        <span class="text-2xl font-semibold tabular-nums">{{ $count['value'] }}</span>
                    @endif

                    @if ($count['value'] > 0)
                        <x-admin.badge variant="warning">needs attention</x-admin.badge>
                    @endif
                </dd>
            </x-admin.card>
        @endforeach
    </dl>

    <section class="mt-6">
        <h2 class="text-base font-semibold tracking-tight">The last seven days</h2>

        <dl class="mt-3 grid gap-4 sm:grid-cols-2">
            <x-admin.card>
                <dt class="text-sm text-admin-muted">Orders placed</dt>
                <dd class="mt-2 text-2xl font-semibold tabular-nums">{{ $ordersThisWeek }}</dd>
            </x-admin.card>
            <x-admin.card>
                <dt class="text-sm text-admin-muted">Revenue from orders paid</dt>
                <dd class="mt-2 text-2xl font-semibold">
                    <x-admin.money :minor="$revenueThisWeek" />
                </dd>
            </x-admin.card>
        </dl>
    </section>

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <section class="min-w-0">
            <h2 class="text-base font-semibold tracking-tight">
                Low stock
                <span class="font-normal text-admin-muted">
                    ({{ $lowStockThreshold }} or fewer)
                </span>
            </h2>

            @if ($lowStockVariants->isEmpty())
                <x-admin.empty-state class="mt-3" message="Every size is above the threshold." />
            @else
                <x-admin.table class="mt-3" caption="Product sizes at or below the low stock threshold">
                    <x-slot:head>
                        <th scope="col" class="px-4 py-2 font-medium">Product</th>
                        <th scope="col" class="px-4 py-2 font-medium">Size</th>
                        <th scope="col" class="px-4 py-2 text-right font-medium">In stock</th>
                    </x-slot:head>

                    @foreach ($lowStockVariants as $variant)
                        <tr>
                            <th scope="row" class="px-4 py-2 font-normal">
                                <x-admin.button
                                    variant="link"
                                    :href="route('admin.products.edit', $variant->product)"
                                >{{ $variant->product->name }}</x-admin.button>
                            </th>
                            <td class="px-4 py-2">{{ $variant->size }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">
                                @if ($variant->stock === 0)
                                    <x-admin.badge variant="danger">Out of stock</x-admin.badge>
                                @else
                                    {{ $variant->stock }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </x-admin.table>
            @endif
        </section>

        <section class="min-w-0">
            <h2 class="text-base font-semibold tracking-tight">Recent orders</h2>

            @if ($recentOrders->isEmpty())
                <x-admin.empty-state class="mt-3" message="No orders yet." />
            @else
                <x-admin.table class="mt-3" caption="The ten most recent orders">
                    <x-slot:head>
                        <th scope="col" class="px-4 py-2 font-medium">Order</th>
                        <th scope="col" class="px-4 py-2 font-medium">Placed</th>
                        <th scope="col" class="px-4 py-2 font-medium">Status</th>
                        <th scope="col" class="px-4 py-2 text-right font-medium">Total</th>
                    </x-slot:head>

                    @foreach ($recentOrders as $order)
                        <tr>
                            <th scope="row" class="px-4 py-2 font-normal">
                                <x-admin.button
                                    variant="link"
                                    class="whitespace-nowrap"
                                    :href="route('admin.orders.show', $order)"
                                >{{ $order->order_number }}</x-admin.button>
                                <span class="block text-xs text-admin-muted">
                                    {{ $order->first_name }} {{ $order->last_name }}
                                </span>
                            </th>
                            <td class="px-4 py-2 whitespace-nowrap">
                                <time datetime="{{ $order->created_at->toIso8601String() }}">
                                    {{ $order->created_at->format('j M Y') }}
                                </time>
                            </td>
                            <td class="px-4 py-2">
                                <x-admin.badge :variant="$order->status->badgeVariant()">
                                    {{ $order->status->label() }}
                                </x-admin.badge>
                            </td>
                            <td class="px-4 py-2 text-right">
                                <x-admin.money :minor="$order->total_minor" />
                            </td>
                        </tr>
                    @endforeach
                </x-admin.table>
            @endif
        </section>
    </div>
</x-admin.layout>
