@php
    $submitted = old('entries');

    /*
     * On a failed save the rows come back as they were typed, at the indices
     * they were submitted under: the error bag is keyed by those, so
     * renumbering here would put every message beside the wrong row.
     */
    $rows = $submitted === null
        ? $entries->values()->all()
        : array_keys($submitted);

    $ticked = $submitted === null
        ? 0
        : count(array_filter($submitted, fn ($row) => filter_var($row['remove'] ?? false, FILTER_VALIDATE_BOOLEAN)));

    $nextIndex = $submitted === null ? $entries->count() : (max(array_keys($submitted)) + 1);
@endphp

<x-admin.layout title="FAQ">
    <x-slot:header>
        <div class="flex min-w-0 items-baseline gap-3">
            <h1 class="text-xl font-semibold tracking-tight">FAQ</h1>
            <span class="text-sm text-admin-muted">{{ $entries->count() }} in all</span>
        </div>
    </x-slot:header>

    <div
        x-data="faqRows({{ $nextIndex }}, {{ $ticked }}, {{ $onHomepage }})"
        x-init="refresh()"
        x-on:row-removal="countRemoval($event); refresh()"
    >
        <p class="mb-4 max-w-2xl text-sm text-admin-muted">
            Drag to set the order. It is editorial, not cosmetic: the storefront’s
            homepage shows the first {{ $onHomepage }} that are switched on, and the help
            page shows them all.
        </p>

        {{-- What the homepage would show if this were saved now, read off the
             rows as they stand: the first few switched on, which is not the
             same as the first few on screen. --}}
        <x-admin.card class="mb-4">
            <h2 class="text-xs font-medium text-admin-muted">On the homepage</h2>

            <ol class="mt-2 list-inside list-decimal space-y-1 text-sm">
                <template x-for="question in featured" :key="question">
                    <li x-text="question"></li>
                </template>
            </ol>

            <p class="mt-2 text-xs text-admin-muted" x-show="featured.length === 0" x-cloak>
                Nothing is switched on, so the homepage shows no questions at all.
            </p>
        </x-admin.card>

        <form method="POST" action="{{ route('admin.faqs.update') }}" class="space-y-4">
            @csrf
            @method('PUT')

            <h2 class="sr-only">Questions</h2>

            <ul
                class="space-y-3"
                x-ref="rows"
                x-on:input="refresh()"
                x-on:change="refresh()"
            >
                @forelse ($rows as $index => $entry)
                    @include('admin.faqs.row', [
                        'index' => $submitted === null ? $index : $entry,
                        'entry' => $submitted === null ? $entry : null,
                    ])
                @empty
                    <li data-empty>
                        <x-admin.empty-state
                            :boxed="false"
                            message="No questions yet. The first one answers whatever customers ask most."
                        />
                    </li>
                @endforelse
            </ul>

            <template x-ref="blank">
                @include('admin.faqs.row', ['index' => '__INDEX__', 'entry' => null, 'blank' => true])
            </template>

            {{-- Above the buttons, and in the danger tone, because this save
                 destroys data: a warning a person meets after they have
                 already reached Save is one they read too late, and the muted
                 tone is what the panel uses where a save loses nothing. --}}
            <p
                x-show="removals > 0"
                x-cloak
                class="rounded-md bg-admin-danger/10 px-4 py-3 text-sm text-admin-danger"
            >
                Saving will delete <span x-text="removals"></span>
                <span x-text="removals === 1 ? 'question' : 'questions'"></span>.
                <span x-text="removals === 1 ? 'It is' : 'They are'"></span>
                gone for good: nothing on the storefront keeps a copy.
            </p>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <x-admin.button variant="quiet" type="button" x-on:click="add()">Add a question</x-admin.button>

                <x-admin.button type="submit">Save questions</x-admin.button>
            </div>
        </form>
    </div>
</x-admin.layout>
