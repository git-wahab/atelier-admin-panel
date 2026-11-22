<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A collection's own fields. Its members are edited by their own request, from
 * either end: here, and from a product's Placement fieldset.
 */
class CollectionRequest extends FormRequest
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
        $id = $this->route('collection')?->getKey();

        return [
            'slug' => [
                $this->slugIsEditable() ? 'required' : 'nullable',
                'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('collections', 'slug')->ignore($id),
            ],
            'name' => ['required', 'string', 'max:160'],
            'name_lead' => ['required', 'string', 'max:120'],
            'name_tail' => ['nullable', 'string', 'max:60'],
            'short' => ['required', 'string', 'max:400'],
            'description' => ['nullable', 'string'],
            'hero_image_path' => ['nullable', 'string', 'max:255'],
            'position' => ['required', 'integer', 'min:0', 'max:32767'],
            'is_active' => ['boolean'],
            'published_at' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.regex' => 'The slug may contain only lowercase letters, numbers and single hyphens.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            // The rendered heading has to reconstruct the full name exactly, or
            // the page title and the collection's name silently disagree.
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
     * Locked once the collection exists, for the reason a product's is: the
     * live URL and every link to it break, and nothing redirects the old one.
     */
    public function slugIsEditable(): bool
    {
        return $this->route('collection') === null || $this->boolean('unlock_slug');
    }

    /**
     * @return array<string, mixed>
     */
    public function collectionAttributes(): array
    {
        $attributes = $this->safe()->except(['slug', 'unlock_slug']);
        $attributes['is_active'] = $this->boolean('is_active');

        if ($this->slugIsEditable()) {
            $attributes['slug'] = $this->input('slug');
        }

        return $attributes;
    }
}
