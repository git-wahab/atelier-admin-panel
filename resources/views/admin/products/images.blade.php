@php
    use App\Enums\ImageRole;

    /*
     * Grouped by role, because role is what decides where an image appears and
     * the only grouping anybody looking at this screen has in mind. Order is
     * per role, so a gallery drag cannot disturb the figures.
     */
    $groups = [
        ImageRole::Hoodie->value => [
            'label' => 'Hoodie',
            'help' => 'The front-facing shot, on the card and at the top of the product page. One only — a second replaces it.',
        ],
        ImageRole::Pair->value => [
            'label' => 'Pair',
            'help' => 'The two-up shot beside it. One only — a second replaces it.',
        ],
        ImageRole::Gallery->value => [
            'label' => 'Gallery',
            'help' => 'The strip under the buy panel, in the order set here.',
        ],
        ImageRole::Figure->value => [
            'label' => 'Figures',
            'help' => 'The artwork section’s plates. Each carries a caption and a note, and may name its own ratio and focal point.',
        ],
    ];

    $byRole = $product->images->sortBy('position')->groupBy(fn ($image) => $image->role->value);

    /*
     * Rows already ticked when the page loaded — after a failed save the ticks
     * come back with the rest of the submission, and the warning has to count
     * them without a change event ever firing.
     */
    $ticked = collect(old('images', []))
        ->filter(fn ($row) => filter_var($row['remove'] ?? false, FILTER_VALIDATE_BOOLEAN))
        ->count();

@endphp

<fieldset x-data="imageSorter({{ $ticked }})" x-on:row-removal="countRemoval($event)">
    <legend class="text-base font-semibold tracking-tight">Images</legend>
    <p class="mt-1 text-sm text-admin-muted">
        Added one at a time, each with its own description: a description read out in
        place of the picture cannot be written before the picture exists, and one
        sentence copied across eight images is worse than none.
    </p>

    <form
        method="POST"
        action="{{ route('admin.products.images', $product) }}"
        enctype="multipart/form-data"
        class="mt-3 space-y-4"
    >
        @csrf
        @method('PUT')

        @foreach ($groups as $role => $group)
            @php $images = $byRole->get($role, collect()); @endphp

            <x-admin.card class="space-y-4">
                <div>
                    <h2 class="text-base font-semibold tracking-tight">{{ $group['label'] }}</h2>
                    <p class="text-sm text-admin-muted">{{ $group['help'] }}</p>
                </div>

                @if ($images->isNotEmpty())
                    <ul class="space-y-3">
                        @foreach ($images->values() as $index => $image)
                            @include('admin.products.image-row', ['image' => $image, 'index' => $index])
                        @endforeach
                    </ul>
                @else
                    <x-admin.empty-state
                        :boxed="false"
                        :message="'No '.strtolower($group['label']).' image yet.'"
                    />
                @endif

                {{--
                    Ratio, focal point and whether the ground is white are set on
                    the stored image rather than asked for here: none of them can
                    be judged before the photograph is on screen.
                --}}
                <div class="space-y-3 border-t border-admin-border pt-4">
                    <x-admin.field
                        :name="'uploads['.$role.'][file]'"
                        :label="'Add '.($role === ImageRole::Figure->value ? 'a figure' : 'an image')"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        help="JPEG, PNG or WebP, up to 8 MB. Its dimensions are read from the file."
                    />

                    <x-admin.field
                        :name="'uploads['.$role.'][alt]'"
                        label="Description of the new image"
                        maxlength="255"
                    />

                    @if ($role === ImageRole::Figure->value)
                        <div class="grid gap-3 sm:grid-cols-2">
                            <x-admin.field
                                :name="'uploads['.$role.'][caption]'"
                                label="Caption"
                                maxlength="120"
                                help="Needed once a file is chosen."
                            />
                            <x-admin.field
                                :name="'uploads['.$role.'][note]'"
                                label="Note"
                                maxlength="255"
                                help="Needed once a file is chosen."
                            />
                        </div>
                    @endif
                </div>
            </x-admin.card>
        @endforeach

        {{-- Saving is the irreversible step: the row goes and so does the
             file behind it. --}}
        <p
            x-show="removals > 0"
            x-cloak
            class="rounded-md bg-admin-danger/10 px-4 py-3 text-sm text-admin-danger"
        >
            Saving will delete <span x-text="removals"></span>
            <span x-text="removals === 1 ? 'image' : 'images'"></span>
            and the <span x-text="removals === 1 ? 'file' : 'files'"></span> behind
            <span x-text="removals === 1 ? 'it' : 'them'"></span>. That cannot be undone.
            Untick one to keep it.
        </p>

        <x-admin.button type="submit">Save images</x-admin.button>
    </form>
</fieldset>
