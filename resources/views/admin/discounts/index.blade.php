<x-admin.layout title="Discounts">
    <x-slot:header>
        <div class="flex min-w-0 items-baseline gap-3">
            <h1 class="text-xl font-semibold tracking-tight">Discounts</h1>
            <span class="text-sm text-admin-muted">{{ $discounts->total() }} shown</span>
        </div>
    </x-slot:header>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-admin-muted">
            Every code, whatever state it is in: a campaign is written as often from an
            expired code as from a live one.
        </p>

        <x-admin.button :href="route('admin.discounts.create')">New code</x-admin.button>
    </div>

    <x-admin.filters class="mb-4">
        <x-admin.field
            name="q"
            label="Search"
            :value="$filters['q'] ?? null"
            placeholder="Code"
        />

        <x-admin.field
            name="state"
            label="State"
            type="select"
            :value="$filters['state'] ?? null"
            :options="$states"
        />
    </x-admin.filters>

    @if ($discounts->isEmpty())
        <x-admin.empty-state
            :message="$filters === []
                ? 'No discount codes yet. The first one is a code a customer types at checkout.'
                : 'No code matches these filters.'"
        />
    @else
        <x-admin.table caption="Discount codes">
            <x-slot:head>
                <th scope="col" class="px-4 py-2 font-medium">Code</th>
                <th scope="col" class="px-4 py-2 font-medium">Type</th>
                <th scope="col" class="px-4 py-2 font-medium">Takes off</th>
                <th scope="col" class="px-4 py-2 font-medium">Redeemed</th>
                <th scope="col" class="px-4 py-2 font-medium">Window</th>
                <th scope="col" class="px-4 py-2 font-medium">State</th>
            </x-slot:head>

            @foreach ($discounts as $discount)
                <tr>
                    <th scope="row" class="whitespace-nowrap px-4 py-2 font-normal">
                        <x-admin.button variant="link" :href="route('admin.discounts.edit', $discount)">
                            {{ $discount->code }}
                        </x-admin.button>
                    </th>

                    <td class="px-4 py-2 text-admin-muted">{{ $discount->type->label() }}</td>

                    <td class="whitespace-nowrap px-4 py-2">{{ $discount->describeValue() }}</td>

                    <td class="whitespace-nowrap px-4 py-2 tabular-nums">
                        {{ $discount->describeRedemptions() }}
                    </td>

                    <td class="whitespace-nowrap px-4 py-2 text-admin-muted">
                        {{ $discount->describeWindow() }}
                    </td>

                    <td class="px-4 py-2">
                        <x-admin.badge :variant="$discount->state()->badgeVariant()">
                            {{ $discount->state()->label() }}
                        </x-admin.badge>
                    </td>
                </tr>
            @endforeach
        </x-admin.table>

        <x-admin.pagination :paginator="$discounts" />
    @endif
</x-admin.layout>
