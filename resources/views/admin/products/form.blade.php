@php
    $saved = $product->exists;
    $priceValue = old('price', $saved ? \App\Support\Money::toDecimal($product->price_minor) : '');
@endphp

<form
    id="product_form"
    method="POST"
    action="{{ $saved ? route('admin.products.update', $product) : route('admin.products.store') }}"
    class="space-y-6"
    x-data="{
        lead: @js((string) old('name_lead', $product->name_lead)),
        tail: @js((string) old('name_tail', $product->name_tail)),
        name: @js((string) old('name', $product->name)),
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
        <p class="mt-1 text-sm text-admin-muted">What the design is called, and where it sits.</p>

        <x-admin.card class="mt-3 space-y-4">
            @if ($saved)
                {{--
                    The slug is locked once a product exists. Changing it breaks
                    the live URL and every link to it — a search result, a
                    message to a customer, a bookmark — so unlocking is a
                    deliberate separate tick rather than something a stray
                    keystroke can do.
                --}}
                <div class="space-y-1">
                    <x-admin.field
                        name="slug"
                        label="Slug"
                        :value="$product->slug"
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
                            <code>/{{ $product->slug }}</code> no longer, and every existing link
                            to this product — search results, messages to customers, bookmarks —
                            stops working. Nothing redirects the old address.
                        </span>
                    </label>
                </div>
            @else
                <x-admin.field
                    name="slug"
                    label="Slug"
                    required
                    help="The URL key, such as whispering-crane-bird. Locked once saved."
                />
            @endif

            <x-admin.field name="name" label="Full name" :value="$product->name" required x-model="name" />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.field
                    name="name_lead"
                    label="Name, lead"
                    :value="$product->name_lead"
                    required
                    x-model="lead"
                    help="Everything but the last words."
                />
                <x-admin.field
                    name="name_tail"
                    label="Name, tail"
                    :value="$product->name_tail"
                    x-model="tail"
                    help="Set in italic by the heading."
                />
            </div>

            {{--
                Shown live rather than discovered on save: the heading has to
                reconstruct the full name exactly, and seeing the rendered
                result is the only way that reads as obvious.
            --}}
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

            <div class="grid gap-4 sm:grid-cols-3">
                <x-admin.field
                    name="number"
                    label="Design number"
                    :value="$product->number"
                    required
                    help="Zero-padded, such as 01."
                />
                <x-admin.field
                    name="position"
                    label="Position"
                    type="number"
                    :value="$product->position ?? 0"
                    required
                    min="0"
                    max="32767"
                />
                <x-admin.field
                    name="published_at"
                    label="Published at"
                    type="datetime-local"
                    :value="$product->published_at?->format('Y-m-d\TH:i')"
                    help="Empty means never published."
                />
            </div>

            <x-admin.field
                name="is_active"
                label="Active"
                type="checkbox"
                :value="$product->is_active ?? true"
                help="Inactive removes it from every public endpoint, and its page returns 404."
            />
        </x-admin.card>
    </fieldset>

    <fieldset>
        <legend class="text-base font-semibold tracking-tight">Commerce</legend>
        <p class="mt-1 text-sm text-admin-muted">
            The base price. A size may override it on the variants below.
        </p>

        <x-admin.card class="mt-3">
            <div class="max-w-xs">
                <x-admin.field
                    name="price"
                    label="Price"
                    type="number"
                    :value="$priceValue"
                    required
                    step="0.01"
                    min="0"
                    :help="'Typed as a decimal, stored to the penny. Currency: '.\App\Support\Money::symbol()"
                />
            </div>
        </x-admin.card>
    </fieldset>

    <fieldset>
        <legend class="text-base font-semibold tracking-tight">Materials</legend>
        <p class="mt-1 text-sm text-admin-muted">What the facts strip shows.</p>

        <x-admin.card class="mt-3">
            <div class="grid gap-4 sm:grid-cols-3">
                <x-admin.field name="fleece" label="Fleece" :value="$product->fleece" required />

                <div
                    class="space-y-1"
                    x-data="{ dot: @js(old('dot_hex', $product->dot_hex ?? '#B87333')) }"
                >
                    <label for="dot_hex" class="block text-sm font-medium text-admin-ink">
                        Thread swatch <span class="text-admin-danger" aria-hidden="true">*</span>
                    </label>
                    <div class="flex items-center gap-2">
                        <input
                            type="color"
                            x-model="dot"
                            aria-label="Pick the thread swatch colour"
                            class="h-9 w-12 rounded-md border border-admin-border"
                        >
                        <input
                            id="dot_hex"
                            name="dot_hex"
                            type="text"
                            x-model="dot"
                            required
                            @if ($errors->has('dot_hex')) aria-invalid="true" aria-describedby="dot_hex_error" @endif
                            class="block w-full rounded-md border px-3 py-2 text-sm tabular-nums
                                   focus:outline-none focus:ring-2 focus:ring-admin-link/30
                                   {{ $errors->has('dot_hex')
                                       ? 'border-admin-danger focus:border-admin-danger'
                                       : 'border-admin-border focus:border-admin-link' }}"
                        >
                    </div>
                    @error('dot_hex')
                        <p id="dot_hex_error" class="text-xs text-admin-danger">{{ $message }}</p>
                    @enderror
                </div>

                <x-admin.field
                    name="threads"
                    label="Threads"
                    :value="$product->threads"
                    required
                    help="Such as “Blue, silver, copper-rose”."
                />
            </div>
        </x-admin.card>
    </fieldset>

    <fieldset>
        <legend class="text-base font-semibold tracking-tight">Copy</legend>
        <p class="mt-1 text-sm text-admin-muted">Everything the product page reads out.</p>

        <x-admin.card class="mt-3 space-y-4">
            <x-admin.field
                name="short"
                label="Short description"
                type="textarea"
                :value="$product->short"
                required
                rows="2"
                help="Card copy and the meta description. At most 400 characters."
            />

            <x-admin.field
                name="description"
                label="Description"
                type="textarea"
                :value="$product->description"
                required
                help="The paragraph beside the buy panel."
            />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.field name="motif" label="Motif" :value="$product->motif" required />
                <x-admin.field name="motif_note" label="Motif note" :value="$product->motif_note" required />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.field
                    name="art_heading_lead"
                    label="Artwork heading, lead"
                    :value="$product->art_heading_lead"
                    required
                />
                <x-admin.field
                    name="art_heading_tail"
                    label="Artwork heading, tail"
                    :value="$product->art_heading_tail"
                    required
                />
            </div>

            <x-admin.field
                name="story"
                label="Story"
                type="textarea"
                :value="$product->story"
                required
                rows="6"
                help="The artwork section's body."
            />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.field
                    name="close_heading_lead"
                    label="Closing heading, lead"
                    :value="$product->close_heading_lead"
                    required
                />
                <x-admin.field
                    name="close_heading_tail"
                    label="Closing heading, tail"
                    :value="$product->close_heading_tail"
                    required
                />
            </div>
        </x-admin.card>
    </fieldset>

    <fieldset>
        <legend class="text-base font-semibold tracking-tight">Placement</legend>
        <p class="mt-1 text-sm text-admin-muted">Where this design appears beside the others.</p>

        <x-admin.card class="mt-3 space-y-4">
            <x-admin.field
                name="is_featured"
                label="Featured on the homepage"
                type="checkbox"
                :value="$product->is_featured ?? false"
                :help="'The homepage holds '.\App\Models\Product::featuredLimit().'. Past that, the index asks which to drop.'"
            />

            <div class="space-y-1">
                <span class="block text-sm font-medium text-admin-ink">Collections</span>
                <p class="text-xs text-admin-muted">
                    Membership only. Where this design sits inside a collection is set on
                    that collection’s own screen; one joining here goes to the end of it.
                </p>

                @php $memberOf = old('collections', $saved ? $product->collections->pluck('id')->all() : []); @endphp

                <div class="grid gap-2 sm:grid-cols-2">
                    @forelse ($collections as $collection)
                        <label class="flex items-center gap-2 text-sm text-admin-ink">
                            <input
                                type="checkbox"
                                name="collections[]"
                                value="{{ $collection->id }}"
                                @checked(in_array($collection->id, $memberOf))
                                class="rounded border-admin-border text-admin-action focus:ring-2 focus:ring-admin-link/30"
                            >
                            {{ $collection->name }}
                        </label>
                    @empty
                        <p class="text-sm text-admin-muted">No collections yet.</p>
                    @endforelse
                </div>
            </div>

            <div class="space-y-1">
                <label for="related" class="block text-sm font-medium text-admin-ink">Related products</label>
                <p class="text-xs text-admin-muted">
                    Shown beneath this one, in the order picked. This product is not offered:
                    a design cannot be related to itself.
                </p>

                @php $relatedIds = old('related', $saved ? $product->related->pluck('id')->all() : []); @endphp

                <select
                    id="related"
                    name="related[]"
                    multiple
                    size="6"
                    class="block w-full rounded-md border border-admin-border px-3 py-2 text-sm
                           focus:border-admin-link focus:outline-none focus:ring-2 focus:ring-admin-link/30"
                >
                    @foreach ($relatable as $candidate)
                        <option value="{{ $candidate->id }}" @selected(in_array($candidate->id, $relatedIds))>
                            {{ $candidate->number }} — {{ $candidate->name }}
                        </option>
                    @endforeach
                </select>
            </div>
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
    <x-admin.button type="submit" form="product_form">
        {{ $saved ? 'Save changes' : 'Create product' }}
    </x-admin.button>

    @if ($saved)
        <x-admin.confirm
            :action="route('admin.products.destroy', $product)"
            trigger="Delete this product"
            title="Delete “{{ $product->name }}”?"
            message="It leaves the catalogue and the public API. Any order already placed keeps its history, because the product is hidden rather than erased."
            confirm-label="Delete it"
        />
    @endif
</div>
