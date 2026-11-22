<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ProductRequest extends FormRequest
{
    /**
     * Every staff member has the same powers; the route's auth middleware is
     * the whole of the authorisation.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $product = $this->route('product');
        $id = $product?->getKey();

        return [
            'slug' => [
                $this->slugIsEditable() ? 'required' : 'nullable',
                'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('products', 'slug')->ignore($id),
            ],
            'name' => ['required', 'string', 'max:160'],
            'name_lead' => ['required', 'string', 'max:120'],
            'name_tail' => ['nullable', 'string', 'max:60'],
            'number' => [
                'required', 'string', 'max:8',
                Rule::unique('products', 'number')->ignore($id),
            ],
            'position' => ['required', 'integer', 'min:0', 'max:32767'],
            'is_active' => ['boolean'],
            'is_featured' => ['boolean'],
            'published_at' => ['nullable', 'date'],

            'price' => ['required', 'numeric', 'min:0', 'max:999999.99'],

            'fleece' => ['required', 'string', 'max:60'],
            'dot_hex' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'threads' => ['required', 'string', 'max:160'],

            'short' => ['required', 'string', 'max:400'],
            'description' => ['required', 'string'],
            'motif' => ['required', 'string', 'max:120'],
            'motif_note' => ['required', 'string', 'max:255'],
            'art_heading_lead' => ['required', 'string', 'max:120'],
            'art_heading_tail' => ['required', 'string', 'max:120'],
            'story' => ['required', 'string'],
            'close_heading_lead' => ['required', 'string', 'max:120'],
            'close_heading_tail' => ['required', 'string', 'max:120'],

            'collections' => ['array'],
            'collections.*' => ['integer', 'exists:collections,id'],
            'related' => ['array', 'max:12'],
            'related.*' => ['integer', 'exists:products,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'dot_hex.regex' => 'The thread swatch must be a six-digit hex colour, such as #B87333.',
            'slug.regex' => 'The slug may contain only lowercase letters, numbers and single hyphens.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            // The rendered heading has to reconstruct the full name exactly, or
            // the page title and the product's name silently disagree.
            $rebuilt = trim($this->string('name_lead').' '.$this->string('name_tail'));

            if ($rebuilt !== trim($this->string('name'))) {
                $validator->errors()->add(
                    'name_lead',
                    'The lead and tail together must read exactly as the full name. '
                    ."They currently read “{$rebuilt}”.",
                );
            }
        });
    }

    /**
     * The slug is locked once a product exists, because changing it breaks the
     * live URL and every link to it. Unlocking is a deliberate, separate tick
     * rather than something a stray keystroke can do.
     */
    public function slugIsEditable(): bool
    {
        return $this->route('product') === null || $this->boolean('unlock_slug');
    }

    /**
     * @return array<string, mixed>
     */
    public function productAttributes(): array
    {
        $attributes = $this->safe()->except(['price', 'collections', 'related', 'slug', 'unlock_slug']);

        // A decimal is what a person types; minor units are what is stored.
        $attributes['price_minor'] = Money::toMinor($this->input('price'));
        $attributes['is_active'] = $this->boolean('is_active');
        $attributes['is_featured'] = $this->boolean('is_featured');

        if ($this->slugIsEditable()) {
            $attributes['slug'] = $this->input('slug');
        }

        return $attributes;
    }

    /**
     * The collections this product is to belong to.
     *
     * Membership only: the pivot's `position` is the product's rank *within*
     * a collection, which this form cannot know — the tick order of a set of
     * checkboxes is not an order at all. The controller works the positions
     * out against what each collection already holds.
     *
     * @return array<int, int>
     */
    public function collectionIds(): array
    {
        return array_values(array_unique(array_map('intval', (array) $this->input('collections', []))));
    }

    /**
     * Related products, in the order they were picked, with the product itself
     * removed: the pivot's own key cannot prevent a self-reference.
     *
     * @return array<int, array{position: int}>
     */
    public function relatedPivot(Product $product): array
    {
        $ids = array_filter(
            (array) $this->input('related', []),
            fn ($id) => (int) $id !== $product->getKey(),
        );

        return $this->pivotFrom($ids);
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return array<int, array{position: int}>
     */
    private function pivotFrom(array $ids): array
    {
        $pivot = [];

        foreach (array_values(array_unique(array_map('intval', $ids))) as $position => $id) {
            $pivot[$id] = ['position' => $position];
        }

        return $pivot;
    }
}
