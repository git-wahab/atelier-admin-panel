@php
    $saved = $collection->exists;
@endphp

<form
    id="collection_form"
    method="POST"
    action="{{ $saved ? route('admin.collections.update', $collection) : route('admin.collections.store') }}"
    class="space-y-6"
    x-data="{
        lead: @js((string) old('name_lead', $collection->name_lead)),
        tail: @js((string) old('name_tail', $collection->name_tail)),
        name: @js((string) old('name', $collection->name)),
        unlockSlug: false,
        get rebuilt() { return [this.lead, this.tail].filter(Boolean).join(' ').trim() },
        get started() { return this.rebuilt !== '' || this.name.trim() !== '' },
        get matches() { return this.rebuilt === this.name.trim() },
    }"
>
    @csrf
    @if ($saved)
        @method('PUT')
    @endif

    <fieldset>
        <legend class="text-base font-semibold tracking-tight">Identity</legend>
        <p class="mt-1 text-sm text-admin-muted">What the collection is called, and where it sits.</p>

        <x-admin.card class="mt-3 space-y-4">
            @if ($saved)
                {{-- Locked once it exists, for the reason a product's slug is. --}}
                <div class="space-y-1">
                    <x-admin.field
                        name="slug"
                        label="Slug"
                        :value="$collection->slug"
                        x-bind:readonly="! unlockSlug"
                        x-bind:class="unlockSlug ? '' : 'bg-admin-surface text-admin-muted'"
                    />

                    <label class="flex items-start gap-2 text-xs text-admin-muted">
                        <input
                            type="checkbox"
                            name="unlock_slug"
                            value="1"
                            x-model="unlockSlug"
                            class="mt-1 rounded border-admin-border text-admin-danger focus:ring-2 focus:ring-admin-link/30"
                        >
                        <span>
                            Let me change the slug. The live URL becomes
                            <code>/{{ $collection->slug }}</code> no longer, and every existing link
                            to this collection stops working. Nothing redirects the old address.
                        </span>
                    </label>
                </div>
            @else
                <x-admin.field
                    name="slug"
                    label="Slug"
                    required
                    help="The URL key, such as winter-flight. Locked once saved."
                />
            @endif

            <x-admin.field name="name" label="Full name" :value="$collection->name" required x-model="name" />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.field
                    name="name_lead"
                    label="Name, lead"
                    :value="$collection->name_lead"
                    required
                    x-model="lead"
                    help="Everything but the last words."
                />
                <x-admin.field
                    name="name_tail"
                    label="Name, tail"
                    :value="$collection->name_tail"
                    x-model="tail"
                    help="Set in italic by the heading."
                />
            </div>

            <div class="rounded-md border border-admin-border bg-admin-surface p-4">
                <p class="text-xs font-medium text-admin-muted">The heading will read</p>
                <p class="mt-1 text-xl tracking-tight">
                    <span x-text="lead"></span>
                    <em class="italic" x-text="tail"></em>
                </p>
                <p class="mt-2 text-xs" x-show="started &amp;&amp; ! matches" x-cloak>
                    <span class="text-admin-danger">
                        That does not match the full name, which reads
                        “<span x-text="name"></span>”.
                    </span>
                </p>
                <p class="mt-2 text-xs text-admin-success" x-show="started &amp;&amp; matches" x-cloak>
                    Matches the full name.
                </p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.field
                    name="position"
                    label="Position"
                    type="number"
                    :value="$collection->position ?? 0"
                    required
                    min="0"
                    max="32767"
                />
                <x-admin.field
                    name="published_at"
                    label="Published at"
                    type="datetime-local"
                    :value="$collection->published_at?->format('Y-m-d\TH:i')"
                    help="Empty means never published."
                />
            </div>

            <x-admin.field
                name="is_active"
                label="Active"
                type="checkbox"
                :value="$collection->is_active ?? true"
                help="Inactive removes it from every public endpoint. Its products are unaffected."
            />
        </x-admin.card>
    </fieldset>

    <fieldset>
        <legend class="text-base font-semibold tracking-tight">Copy</legend>
        <p class="mt-1 text-sm text-admin-muted">What the collection’s own page reads out.</p>

        <x-admin.card class="mt-3 space-y-4">
            <x-admin.field
                name="short"
                label="Short description"
                type="textarea"
                :value="$collection->short"
                required
                rows="2"
                help="Card copy and the meta description. At most 400 characters."
            />

            <x-admin.field
                name="description"
                label="Description"
                type="textarea"
                :value="$collection->description"
                help="Optional. The paragraph under the heading."
            />

            <x-admin.field
                name="hero_image_path"
                label="Hero image path"
                :value="$collection->hero_image_path"
                maxlength="255"
                help="Optional, relative to the image disk — such as collections/winter-flight.webp."
            />
        </x-admin.card>
    </fieldset>

</form>

    {{--
        The action row sits OUTSIDE the form, and the submit reaches back into
        it by id.

        The confirm dialog renders a form of its own. Nested inside this one the
        parser drops its opening tag and keeps its children, so the dialog's
        @csrf and @method('DELETE') end up in THIS form — two `_method` inputs,
        last one wins, and "Save changes" silently deleted the record.
    --}}
<div class="mt-6 flex flex-wrap items-center justify-between gap-3">
    <x-admin.button type="submit" form="collection_form">
        {{ $saved ? 'Save changes' : 'Create collection' }}
    </x-admin.button>

    @if ($saved)
        <x-admin.confirm
            :action="route('admin.collections.destroy', $collection)"
            trigger="Delete this collection"
            title="Delete “{{ $collection->name }}”?"
            message="It leaves the storefront and the public API. Its products are untouched: only the grouping goes, and each product keeps its other collections."
            confirm-label="Delete it"
        />
    @endif
</div>
