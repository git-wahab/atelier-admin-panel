<x-admin.layout :title="$message->topic">
    <x-slot:header>
        <div class="min-w-0">
            <div class="flex min-w-0 items-center gap-3">
                <h1 class="truncate text-xl font-semibold tracking-tight">{{ $message->topic }}</h1>

                <x-admin.badge :variant="$message->status->badgeVariant()">
                    {{ $message->status->label() }}
                </x-admin.badge>
            </div>

            <p class="text-sm text-admin-muted">
                From {{ $message->name }},
                <time datetime="{{ $message->created_at->toIso8601String() }}">
                    {{ $message->created_at->format('j M Y, H:i') }}
                </time>
            </p>
        </div>
    </x-slot:header>

    <section class="mb-6">
        <h2 class="sr-only">Actions</h2>

        <div class="flex flex-wrap items-center gap-3">
            {{-- Going to the mail client is a link, however it is styled: the
                 panel sends nothing itself. --}}
            <x-admin.button :href="$message->replyLink()">Reply by email</x-admin.button>

            @if ($message->isHandled())
                <p class="text-sm text-admin-muted">
                    Handled by {{ $message->handler?->name ?? 'a since-removed account' }},
                    {{-- The closing full stop sits against the time, or Blade's
                         newline lands between them and reads as a stray gap. --}}
                    <time datetime="{{ $message->handled_at->toIso8601String() }}"
                    >{{ $message->handled_at->format('j M Y, H:i') }}</time>.
                </p>
            @else
                <form method="POST" action="{{ route('admin.messages.handle', $message) }}">
                    @csrf
                    <x-admin.button variant="quiet" type="submit">Mark handled</x-admin.button>
                </form>
            @endif
        </div>
    </section>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="min-w-0 space-y-6 xl:col-span-2">
            <section class="min-w-0">
                <h2 class="text-base font-semibold tracking-tight">The message</h2>

                <x-admin.card class="mt-3">
                    {{-- Line breaks preserved and nothing else interpreted: it
                         is somebody's typing, not markup. --}}
                    <p class="whitespace-pre-line text-sm text-admin-ink">{{ $message->message }}</p>
                </x-admin.card>
            </section>
        </div>

        <div class="min-w-0 space-y-6">
            <section class="min-w-0">
                <h2 class="text-base font-semibold tracking-tight">Who wrote in</h2>

                <x-admin.card class="mt-3">
                    <dl class="space-y-3 text-sm">
                        <div>
                            <dt class="text-xs text-admin-muted">Name</dt>
                            <dd>{{ $message->name }}</dd>
                        </div>

                        <div class="min-w-0">
                            <dt class="text-xs text-admin-muted">Email</dt>
                            <dd class="truncate">
                                <x-admin.button variant="link" :href="'mailto:'.$message->email">
                                    {{ $message->email }}
                                </x-admin.button>
                            </dd>
                        </div>

                        <div>
                            <dt class="text-xs text-admin-muted">Order reference</dt>
                            <dd>
                                @if ($message->order_reference)
                                    <x-admin.button
                                        variant="link"
                                        :href="route('admin.orders.index', ['q' => $message->order_reference, 'status' => \App\Support\OrderIndexQuery::ANY_STATUS])"
                                        class="tabular-nums"
                                    >{{ $message->order_reference }}</x-admin.button>
                                @else
                                    <span class="text-admin-muted">None given</span>
                                @endif
                            </dd>
                        </div>
                    </dl>
                </x-admin.card>
            </section>

            <section class="min-w-0">
                <h2 class="text-base font-semibold tracking-tight">Others from this address</h2>

                @if ($others->isEmpty())
                    <x-admin.empty-state class="mt-3" message="Nothing else from this address." />
                @else
                    <x-admin.card class="mt-3">
                        <ul class="space-y-3 text-sm">
                            @foreach ($others as $other)
                                <li class="min-w-0">
                                    <x-admin.button
                                        variant="link"
                                        :href="route('admin.messages.show', $other)"
                                        class="block max-w-full truncate"
                                    >{{ $other->topic }}</x-admin.button>

                                    <span class="block text-xs text-admin-muted">
                                        <time datetime="{{ $other->created_at->toIso8601String() }}">
                                            {{ $other->created_at->format('j M Y') }}
                                        </time>
                                        · {{ $other->status->label() }}
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </x-admin.card>
                @endif
            </section>
        </div>
    </div>
</x-admin.layout>
