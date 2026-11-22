<?php

namespace App\Http\Requests\Admin;

use App\Enums\ImageRatio;
use App\Enums\ImageRole;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\FocalPoint;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A product's images, saved as one set: the metadata of those already stored,
 * the ones ticked for removal, and at most one new file per role.
 *
 * One file per role per save, each with its own `alt` typed beside it. A
 * multiple-file input cannot ask for an alt per file before the files exist,
 * and a generic alt copied across eight images is worse than none.
 */
class ProductImageRequest extends FormRequest
{
    /**
     * The product's stored images, read once: validation, the figure check and
     * the row accessors all need them, and they cannot change mid-request.
     *
     * @var Collection<int, ProductImage>|null
     */
    private ?EloquentCollection $images = null;

    /**
     * Every staff member has the same powers; the route's auth middleware is
     * the whole of the authorisation.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Rows are keyed by image id, so a key that is not this product's image is
     * dropped before any rule runs rather than rejected: it cannot have come
     * from the form, and nothing the form did not send is worth a message.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'images' => array_intersect_key(
                (array) $this->input('images', []),
                $this->images()->all(),
            ),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'images' => ['array'],
            'images.*.alt' => ['required', 'string', 'max:255'],
            'images.*.caption' => ['nullable', 'string', 'max:120'],
            'images.*.note' => ['nullable', 'string', 'max:255'],
            'images.*.ratio' => ['nullable', Rule::enum(ImageRatio::class)],
            'images.*.focal_position' => ['nullable', Rule::in(FocalPoint::values())],
            'images.*.is_plain' => ['boolean'],
            'images.*.position' => ['required', 'integer', 'min:0', 'max:32767'],
            'images.*.remove' => ['boolean'],

            'uploads' => ['array'],

            /*
             * Stored as uploaded. The spec's WebP conversion and second stored
             * width are a later piece of work, not something this request has
             * quietly already done.
             */
            'uploads.*.file' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'uploads.*.alt' => ['nullable', 'required_with:uploads.*.file', 'string', 'max:255'],
            'uploads.*.caption' => ['nullable', 'string', 'max:120'],
            'uploads.*.note' => ['nullable', 'string', 'max:255'],
            'uploads.*.ratio' => ['nullable', Rule::enum(ImageRatio::class)],
            'uploads.*.focal_position' => ['nullable', Rule::in(FocalPoint::values())],
            'uploads.*.is_plain' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'uploads.*.alt.required_with' => 'Describe the image before adding it. '
                .'The description is read out in place of the picture, so it cannot be left for later.',
        ];
    }

    /**
     * Without these, a message reads "The images.14.alt field is required." —
     * a dot path and a database id, neither of which means anything to the
     * person looking at a field labelled Description.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'images.*.alt' => 'description',
            'images.*.caption' => 'caption',
            'images.*.note' => 'note',
            'images.*.ratio' => 'ratio',
            'images.*.focal_position' => 'focal point',
            'images.*.position' => 'order',
            'uploads.*.file' => 'image',
            'uploads.*.alt' => 'description',
            'uploads.*.caption' => 'caption',
            'uploads.*.note' => 'note',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            // A figure's caption and note are what the section reads out
            // beside it; a figure without them renders as a bare photograph.
            foreach ($this->figureRows() as $key => $row) {
                foreach (['caption', 'note'] as $required) {
                    if (trim((string) ($row[$required] ?? '')) === '') {
                        $validator->errors()->add(
                            "{$key}.{$required}",
                            'A figure needs both a caption and a note.',
                        );
                    }
                }
            }
        });
    }

    /**
     * The stored images, keyed by id: what to write, and whether the row goes.
     *
     * @return array<int, array{attributes: array<string, mixed>, remove: bool}>
     */
    public function storedRows(): array
    {
        $rows = [];

        foreach ($this->validated('images', []) as $id => $row) {
            // The stored role decides which columns this row may write, not
            // which fields the request happened to carry.
            $image = $this->images()->get((int) $id);

            $rows[(int) $id] = [
                'attributes' => $this->metadata($row, $image->role, writesRole: false),
                'remove' => filter_var($row['remove'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        return $rows;
    }

    /**
     * The new files, keyed by role.
     *
     * @return array<string, array{file: UploadedFile, attributes: array<string, mixed>}>
     */
    public function newFiles(): array
    {
        $files = [];

        foreach (ImageRole::cases() as $role) {
            $file = $this->file("uploads.{$role->value}.file");

            if ($file === null) {
                continue;
            }

            $files[$role->value] = [
                'file' => $file,
                'attributes' => $this->metadata(
                    (array) $this->input("uploads.{$role->value}", []),
                    $role,
                    writesRole: true,
                ),
            ];
        }

        return $files;
    }

    public function product(): Product
    {
        $product = $this->route('product');

        return $product instanceof Product ? $product : Product::query()->findOrFail($product);
    }

    /**
     * The columns a form row writes. Everything a figure carries is kept for
     * figures only: the other roles have the columns, but nothing reads them,
     * and a caption on a gallery image would never be shown to anybody.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function metadata(array $row, ImageRole $role, bool $writesRole): array
    {
        $attributes = ['alt' => $row['alt'] ?? ''];

        if ($writesRole) {
            $attributes['role'] = $role;
        }

        if (array_key_exists('position', $row)) {
            $attributes['position'] = (int) $row['position'];
        }

        if ($role !== ImageRole::Figure) {
            return $attributes;
        }

        return $attributes + [
            'caption' => $this->blankToNull($row['caption'] ?? null),
            'note' => $this->blankToNull($row['note'] ?? null),
            'ratio' => $this->blankToNull($row['ratio'] ?? null),
            'focal_position' => $this->blankToNull($row['focal_position'] ?? null),
            'is_plain' => filter_var($row['is_plain'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /**
     * The rows that must carry a caption and a note: a stored figure that is
     * not on its way out, and a figure being added.
     *
     * @return array<string, array<string, mixed>>
     */
    private function figureRows(): array
    {
        $rows = [];

        foreach ((array) $this->input('images', []) as $id => $row) {
            $image = $this->images()->get((int) $id);
            $isLeaving = filter_var($row['remove'] ?? false, FILTER_VALIDATE_BOOLEAN);

            if ($image?->role === ImageRole::Figure && ! $isLeaving) {
                $rows["images.{$id}"] = (array) $row;
            }
        }

        if ($this->file('uploads.figure.file') !== null) {
            $rows['uploads.figure'] = (array) $this->input('uploads.figure', []);
        }

        return $rows;
    }

    /**
     * @return Collection<int, ProductImage>
     */
    private function images(): EloquentCollection
    {
        return $this->images ??= $this->product()->images()->get()->keyBy('id');
    }

    private function blankToNull(mixed $value): mixed
    {
        return $value === '' ? null : $value;
    }
}
