@props([
    'action',
    'method' => 'DELETE',
    'title' => 'Are you sure?',
    'message' => 'This cannot be undone.',
    'confirmLabel' => 'Confirm',
    'trigger' => 'Delete',
    'tone' => 'danger',
    'open' => false,
])

@php
    /*
     * Deleting is not the only thing worth stopping to confirm: an order's
     * status changes are irreversible too, and some of them need a field
     * filled in before they can run. `tone` is what lets one of those open the
     * same panel without being painted as a deletion.
     */
    $tones = [
        'danger' => ['trigger' => 'link-danger', 'confirm' => 'danger'],
        'neutral' => ['trigger' => 'quiet', 'confirm' => 'primary'],
    ];

    $variants = $tones[$tone] ?? $tones['danger'];
@endphp

{{--
    Every destructive action confirms. Alpine holds the open state because the
    panel is local to this control; nothing else on the page needs to know.
--}}
{{-- `open` starts true when the submission this dialog carries came back
     with errors: the messages are inside it, and a closed panel hides them. --}}
<div x-data="{ open: @js((bool) $open) }" class="inline-block">
    <x-admin.button :variant="$variants['trigger']" x-on:click="open = true" {{ $attributes }}>
        {{ $trigger }}
    </x-admin.button>

    <div
        x-show="open"
        x-cloak
        x-on:keydown.escape.window="open = false"
        class="fixed inset-0 z-50 flex items-center justify-center bg-admin-ink/50 p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="confirm_title_{{ $id = \Illuminate\Support\Str::random(6) }}"
    >
        <x-admin.card padding="lg" x-on:click.outside="open = false" class="w-full max-w-md shadow-lg">
            <h2 id="confirm_title_{{ $id }}" class="text-base font-semibold text-admin-ink">{{ $title }}</h2>
            <p class="mt-2 text-sm text-admin-muted">{{ $message }}</p>

            {{-- One form around the slot and the confirm button: fields a
                 caller puts in the slot are part of what it is confirming, and
                 outside the form they would render and then post nothing. --}}
            <form method="POST" action="{{ $action }}">
                @csrf
                @method($method)

                @if ($slot->isNotEmpty())
                    <div class="mt-4 space-y-3 text-left">{{ $slot }}</div>
                @endif

                <div class="mt-6 flex justify-end gap-2">
                    <x-admin.button variant="quiet" type="button" x-on:click="open = false">Cancel</x-admin.button>
                    <x-admin.button :variant="$variants['confirm']" type="submit">{{ $confirmLabel }}</x-admin.button>
                </div>
            </form>
        </x-admin.card>
    </div>
</div>
