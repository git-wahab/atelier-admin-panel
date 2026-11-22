@php
    use App\Enums\ImageRatio;
    use App\Enums\ImageRole;
    use App\Support\FocalPoint;
    use Illuminate\Support\Facades\Storage;

    /**
     * One stored image. Figures carry the fields the artwork section reads out
     * beside them; the other roles carry a description and their order.
     *
     * @var \App\Models\ProductImage $image
     * @var int $index
     */
    $field = "images[{$image->getKey()}]";
    $isFigure = $image->role === ImageRole::Figure;
    $focal = old("images.{$image->getKey()}.focal_position", $image->focal_position);
    $wasRemoved = filter_var(old("images.{$image->getKey()}.remove", false), FILTER_VALIDATE_BOOLEAN);

    /*
     * The grid is hand-written because the field component has no radio-group
     * kind, so it has to carry its own wiring — the same wiring the product
     * form's colour picker writes for the same reason.
     */
    $focalId = 'image_'.$image->getKey().'_focal';
    $focalError = ($errors ?? new \Illuminate\Support\ViewErrorBag)
        ->first("images.{$image->getKey()}.focal_position");
    $focalDescribedBy = $focalId.'_help'.($focalError ? ' '.$focalId.'_error' : '');
@endphp

{{-- Seeded from the submission, for the reason variant-row.blade.php states:
     x-model writes the component's value into the element on init. --}}
<li
    x-data="{ removed: @js($wasRemoved) }"
    x-bind:class="removed ? 'opacity-50' : ''"
    x-on:dragover="over($event, $el)"
    class="flex flex-wrap items-start gap-4 rounded-md border border-admin-border p-3"
>
    {{-- The handle carries the drag, not the whole row: a row that is itself
         draggable fights the text selection in its own fields. --}}
    <span
        draggable="true"
        x-on:dragstart="start($event, $el.closest('li'))"
        x-on:dragend="end()"
        class="shrink-0 cursor-move select-none pt-2 text-admin-muted"
        title="Drag to reorder"
        aria-hidden="true"
    >⠿</span>

    <img
        src="{{ Storage::url($image->path) }}"
        alt=""
        width="{{ $image->width }}"
        height="{{ $image->height }}"
        class="h-28 w-24 shrink-0 rounded-md border border-admin-border object-cover"
        @if ($focal) style="object-position: {{ $focal }}" @endif
    >

    {{-- `basis-64` is what makes the row wrap instead of crushing: with
         `min-w-0` and no basis this column shrinks towards nothing on a narrow
         screen, one word to a line, rather than moving under the photograph. --}}
    <div class="min-w-0 flex-1 basis-64 space-y-3">
        <x-admin.field
            :name="$field.'[alt]'"
            label="Description"
            :value="$image->alt"
            required
            maxlength="255"
            help="Read out in place of the picture, so it describes what is in it."
        />

        @if ($isFigure)
            <div class="grid gap-3 sm:grid-cols-2">
                <x-admin.field
                    :name="$field.'[caption]'"
                    label="Caption"
                    :value="$image->caption"
                    required
                    maxlength="120"
                />

                <x-admin.field
                    :name="$field.'[ratio]'"
                    label="Ratio"
                    type="select"
                    :value="$image->ratio?->value"
                    placeholder="The section's own"
                    :options="collect(ImageRatio::cases())->mapWithKeys(fn ($ratio) => [$ratio->value => $ratio->label()])->all()"
                />
            </div>

            <x-admin.field
                :name="$field.'[note]'"
                label="Note"
                :value="$image->note"
                required
                maxlength="255"
                help="The line beneath the caption."
            />

            {{--
                Nine fixed places rather than a typed pair: `50% 20%` is a guess
                nobody can check, and these cover every framing decision a
                photograph of a hoodie actually needs.
            --}}
            <fieldset class="space-y-1">
                <legend class="block text-sm font-medium text-admin-ink">Focal point</legend>
                <p id="{{ $focalId }}_help" class="text-xs text-admin-muted">
                    Which part stays in frame when the photograph is cropped.
                </p>

                <div class="flex items-center gap-3">
                    <div class="inline-grid grid-cols-3 gap-1">
                        @foreach (FocalPoint::all() as $point => $label)
                            <label>
                                <input
                                    type="radio"
                                    name="{{ $field }}[focal_position]"
                                    value="{{ $point }}"
                                    @checked($focal === $point)
                                    aria-describedby="{{ $focalDescribedBy }}"
                                    @if ($focalError) aria-invalid="true" @endif
                                    class="peer sr-only"
                                >
                                <span
                                    class="block size-8 cursor-pointer rounded-sm border border-admin-border bg-admin-surface
                                           hover:border-admin-action
                                           peer-checked:border-admin-action peer-checked:bg-admin-action
                                           peer-focus-visible:ring-2 peer-focus-visible:ring-admin-link/40"
                                ></span>
                                <span class="sr-only">{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>

                    <label class="flex items-center gap-2 text-xs text-admin-muted">
                        <input
                            type="radio"
                            name="{{ $field }}[focal_position]"
                            value=""
                            @checked($focal === null || $focal === '')
                            aria-describedby="{{ $focalDescribedBy }}"
                            @if ($focalError) aria-invalid="true" @endif
                            class="border-admin-border text-admin-action focus:ring-2 focus:ring-admin-link/30"
                        >
                        None — the storefront's own default
                    </label>
                </div>

                @if ($focalError)
                    <p id="{{ $focalId }}_error" class="text-xs text-admin-danger">{{ $focalError }}</p>
                @endif
            </fieldset>

            <x-admin.field
                :name="$field.'[is_plain]'"
                label="White ground"
                type="checkbox"
                :value="$image->is_plain"
                help="Artwork on white, so the panel behind it is tinted rather than left white."
            />
        @endif
    </div>

    <div class="w-24 shrink-0 space-y-3">
        {{-- Typed as well as dragged: a drag rewrites this field, and the field
             is how the order is reachable without a mouse. --}}
        <x-admin.field
            :name="$field.'[position]'"
            label="Order"
            type="number"
            :value="$index"
            required
            min="0"
            max="32767"
            data-position="1"
            class="tabular-nums"
        />

        <x-admin.field
            :name="$field.'[remove]'"
            label="Remove"
            type="checkbox"
            :value="false"
            x-model="removed"
            x-on:change="$dispatch('row-removal', { on: $event.target.checked })"
        />
    </div>
</li>
