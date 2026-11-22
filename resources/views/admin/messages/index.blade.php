<x-admin.layout title="Messages">
    <x-slot:header>
        <div class="flex min-w-0 items-baseline gap-3">
            <h1 class="text-xl font-semibold tracking-tight">Messages</h1>
            <span class="text-sm text-admin-muted">{{ $messages->total() }} shown</span>
        </div>
    </x-slot:header>

    {{--
        An inbox opens on what nobody has dealt with yet. Said out loud for the
        reason the orders screen says it: a filtered view nobody applied is
        otherwise indistinguishable from an empty inbox.
    --}}
    @if ($isDefaultView)
        <p class="mb-4 text-sm text-admin-muted">
            New messages — what nobody has answered yet. Change the status filter to see the rest.
        </p>
    @endif

    <x-admin.filters class="mb-4">
        <x-admin.field
            name="q"
            label="Search"
            :value="$filters['q'] ?? null"
            placeholder="Name, email or order number"
        />

        <x-admin.field
            name="status"
            label="Status"
            type="select"
            :value="$filters['status'] ?? null"
            :options="$statuses"
        />
    </x-admin.filters>

    @if ($messages->isEmpty())
        <x-admin.empty-state
            :message="$isDefaultView
                ? 'Nothing new. Change the status filter to see messages already handled.'
                : 'No message matches these filters.'"
        />
    @else
        <x-admin.table caption="Contact messages">
            <x-slot:head>
                <th scope="col" class="px-4 py-2 font-medium">Received</th>
                <th scope="col" class="px-4 py-2 font-medium">From</th>
                <th scope="col" class="px-4 py-2 font-medium">Email</th>
                <th scope="col" class="px-4 py-2 font-medium">Subject</th>
                <th scope="col" class="px-4 py-2 font-medium">Order</th>
                <th scope="col" class="px-4 py-2 font-medium">Status</th>
            </x-slot:head>

            @foreach ($messages as $message)
                {{-- Unread in bold: this is an inbox, and that is the one
                     convention every person already arrives knowing. --}}
                <tr class="{{ $message->isHandled() ? '' : 'font-medium' }}">
                    <td class="whitespace-nowrap px-4 py-2 text-admin-muted">
                        <time datetime="{{ $message->created_at->toIso8601String() }}">
                            {{ $message->created_at->format('j M Y') }}
                        </time>
                    </td>

                    <th scope="row" class="px-4 py-2 font-normal">
                        <x-admin.button variant="link" :href="route('admin.messages.show', $message)">
                            {{ $message->name }}
                        </x-admin.button>
                    </th>

                    <td class="px-4 py-2">
                        {{-- A mailto, because answering is the next thing staff
                             do from this row. --}}
                        <x-admin.button variant="link" :href="'mailto:'.$message->email">
                            {{ $message->email }}
                        </x-admin.button>
                    </td>

                    <td class="min-w-0 px-4 py-2">
                        <span class="block max-w-xs truncate" title="{{ $message->topic }}">
                            {{ $message->topic }}
                        </span>
                    </td>

                    <td class="whitespace-nowrap px-4 py-2 tabular-nums text-admin-muted">
                        {{ $message->order_reference ?? '—' }}
                    </td>

                    <td class="px-4 py-2">
                        <x-admin.badge :variant="$message->status->badgeVariant()">
                            {{ $message->status->label() }}
                        </x-admin.badge>
                    </td>
                </tr>
            @endforeach
        </x-admin.table>

        <x-admin.pagination :paginator="$messages" />
    @endif
</x-admin.layout>
