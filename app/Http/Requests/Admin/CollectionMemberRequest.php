<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The products in a collection, saved as one ordered set.
 *
 * Order is the pivot's own `position`, not the product's: a product sits in
 * several collections and holds a different place in each.
 */
class CollectionMemberRequest extends FormRequest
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
     * A row ticked for removal is lifted out before any rule runs: it is a
     * pivot row on its way out, and nothing about it is worth validating.
     *
     * Each kept row stays at the index it was submitted under, because Laravel
     * flashes the original request input: renumbering here would put every
     * message one row out of step with the field it is about.
     */
    protected function prepareForValidation(): void
    {
        $kept = [];

        foreach ((array) $this->input('members', []) as $index => $row) {
            $row = (array) $row;

            if (! filter_var($row['remove'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $kept[$index] = $row;
            }
        }

        $this->merge(['members' => $kept]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'members' => ['array'],
            'members.*.id' => ['required', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'members.*.position' => ['required', 'integer', 'min:0', 'max:32767'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'members.*.id' => 'product',
            'members.*.position' => 'order',
        ];
    }

    /**
     * The pivot as `sync()` wants it: product id to its place in this
     * collection. A product named twice keeps its first place rather than
     * failing — the same product cannot sit in one collection twice, and the
     * pivot's own key says so.
     *
     * @return array<int, array{position: int}>
     */
    public function pivot(): array
    {
        $pivot = [];

        foreach ($this->validated('members', []) as $row) {
            $id = (int) $row['id'];

            if (! array_key_exists($id, $pivot)) {
                $pivot[$id] = ['position' => (int) $row['position']];
            }
        }

        return $pivot;
    }
}
