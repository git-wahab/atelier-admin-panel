<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductBulkRequest extends FormRequest
{
    /**
     * Each action is reversible, which is what makes it safe to apply to forty
     * rows at once. Deleting is not among them, and is not merely hidden: a
     * request naming it fails validation.
     *
     * @var array<int, string>
     */
    public const ACTIONS = [
        'activate', 'deactivate', 'feature', 'unfeature',
        'add_to_collection', 'remove_from_collection',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(self::ACTIONS)],
            'products' => ['required', 'array', 'min:1'],
            'products.*' => ['integer', 'exists:products,id'],
            'collection' => [
                Rule::requiredIf(fn () => in_array(
                    $this->input('action'),
                    ['add_to_collection', 'remove_from_collection'],
                    strict: true,
                )),
                'nullable', 'integer', 'exists:collections,id',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'products.required' => 'Pick at least one product first.',
            'collection.required' => 'Choose which collection to use.',
        ];
    }
}
