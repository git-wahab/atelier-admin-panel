<x-admin.layout title="Staff">
    <x-slot:header>
        <div class="flex min-w-0 items-baseline gap-3">
            <h1 class="text-xl font-semibold tracking-tight">Staff</h1>
            <span class="text-sm text-admin-muted">
                {{ $activeCount }} of {{ $staff->count() }} can sign in
            </span>
        </div>
    </x-slot:header>

    <p class="mb-4 max-w-2xl text-sm text-admin-muted">
        Everybody with a way into this panel. A short list, so it is not paginated, and nobody is
        ever removed from it: a staff member's name sits on the orders they moved and the stock
        they counted, so an account is deactivated rather than deleted when somebody leaves.
    </p>

    {{-- A named group of fields, written the way the panel writes one: the
         legend is what ties the name to the fields it covers, which a heading
         sitting above a card does not do. --}}
    <form method="POST" action="{{ route('admin.staff.store') }}" class="mb-6">
        @csrf

        <fieldset>
            <legend class="text-base font-semibold tracking-tight">Invite somebody</legend>

            <p class="mt-1 max-w-2xl text-sm text-admin-muted">
                They are emailed a link to set their own password, so nobody else ever knows it —
                you included. The link is the same one “Forgotten your password?” sends, so it
                expires the same way.
            </p>

            <x-admin.card padding="lg" class="mt-3 space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-admin.field name="name" label="Name" required autocomplete="off" />

                    <x-admin.field
                        name="email"
                        label="Email address"
                        type="email"
                        required
                        autocomplete="off"
                        help="Where the invitation goes, and the address they sign in with."
                    />
                </div>

                <div>
                    <x-admin.button type="submit">Send invitation</x-admin.button>
                </div>
            </x-admin.card>
        </fieldset>
    </form>

    <x-admin.table caption="Staff accounts">
        <x-slot:head>
            <th scope="col" class="px-4 py-2 font-medium">Name</th>
            <th scope="col" class="px-4 py-2 font-medium">Email</th>
            <th scope="col" class="px-4 py-2 font-medium">Can sign in</th>
            <th scope="col" class="px-4 py-2 font-medium">Last signed in</th>
            <th scope="col" class="px-4 py-2 font-medium">Actions</th>
        </x-slot:head>

        @foreach ($staff as $member)
            @php
                /*
                 * The same rule the endpoint runs. Asked here so the row shows
                 * a button only where the post would be accepted, and names
                 * the same reason where it would not.
                 */
                $blocker = $member->deactivationBlocker(auth()->user());
            @endphp

            <tr>
                <th scope="row" class="px-4 py-2 font-normal">
                    {{ $member->name }}

                    @if ($member->is(auth()->user()))
                        <span class="text-admin-muted">(you)</span>
                    @endif
                </th>

                <td class="px-4 py-2">
                    <x-admin.button variant="link" :href="'mailto:'.$member->email">
                        {{ $member->email }}
                    </x-admin.button>
                </td>

                <td class="px-4 py-2">
                    @if ($member->isActive())
                        <x-admin.badge variant="success">Yes</x-admin.badge>
                    @else
                        <x-admin.badge variant="neutral">Deactivated</x-admin.badge>
                    @endif
                </td>

                <td class="whitespace-nowrap px-4 py-2 text-admin-muted">
                    @if ($member->last_signed_in_at === null)
                        {{-- An invitation that was never taken up looks exactly
                             like this, which is the thing worth noticing. --}}
                        Never
                    @else
                        <time datetime="{{ $member->last_signed_in_at->toIso8601String() }}">
                            {{ $member->last_signed_in_at->format('j M Y, H:i') }}
                        </time>
                    @endif
                </td>

                <td class="px-4 py-2">
                    @if (! $member->isActive())
                        <form method="POST" action="{{ route('admin.staff.reactivate', $member) }}">
                            @csrf
                            <x-admin.button variant="quiet" type="submit">Reactivate</x-admin.button>
                        </form>
                    @elseif ($blocker !== null)
                        <p class="max-w-xs text-xs text-admin-muted">{{ $blocker }}</p>
                    @else
                        <x-admin.confirm
                            :action="route('admin.staff.deactivate', $member)"
                            method="POST"
                            tone="neutral"
                            trigger="Deactivate"
                            confirm-label="Deactivate"
                            :title="'Deactivate '.$member->name.'?'"
                            message="They lose access straight away. Nothing they have already done is removed, and you can reactivate the account later."
                        />
                    @endif
                </td>
            </tr>
        @endforeach
    </x-admin.table>
</x-admin.layout>
