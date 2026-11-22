<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Every FAQ entry, submitted as one repeating form.
 *
 * The whole list posts at once because it is read and edited as a list: the
 * order is editorial, and moving an answer up is the same sitting as fixing
 * its wording.
 */
class FaqRequest extends FormRequest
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
     * Rows ticked for removal are lifted out before any rule runs, the way the
     * sizes form does it: a row on its way out has nothing worth validating,
     * and half-filled it would fail rules about the very fields being deleted.
     *
     * Each kept row stays at the index it was submitted under. Laravel flashes
     * the original request input, not this merged bag, so renumbering here
     * would put every message one row out of step with its field.
     */
    protected function prepareForValidation(): void
    {
        $kept = [];
        $removed = [];

        foreach ((array) $this->input('entries', []) as $index => $row) {
            $row = (array) $row;

            if (filter_var($row['remove'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                if (($row['id'] ?? '') !== '') {
                    $removed[] = (int) $row['id'];
                }

                continue;
            }

            $kept[$index] = $row;
        }

        $this->merge(['entries' => $kept, 'remove' => $removed]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'entries' => ['array', 'max:100'],
            'entries.*.id' => ['nullable', 'integer', Rule::exists('faqs', 'id')],
            'entries.*.question' => ['required', 'string', 'max:255'],
            'entries.*.answer' => ['required', 'string', 'max:5000'],
            'entries.*.is_active' => ['boolean'],

            'remove' => ['array'],
            'remove.*' => ['integer', Rule::exists('faqs', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'entries.*.question' => 'question',
            'entries.*.answer' => 'answer',
        ];
    }

    /**
     * The rows to write, each with the id it belongs to or null for a new one.
     *
     * Position is counted off the submitted order rather than posted as a
     * field. Fields post in the order they sit in, and dragging moves the row
     * itself, so the list on screen is the list that saves — with no hidden
     * number beside it to fall out of step.
     *
     * @return list<array{id: ?int, attributes: array<string, mixed>}>
     */
    public function rows(): array
    {
        $rows = [];
        $position = 0;

        foreach ((array) $this->input('entries', []) as $row) {
            $row = (array) $row;

            $rows[] = [
                'id' => ($row['id'] ?? '') === '' ? null : (int) $row['id'],
                'attributes' => [
                    'question' => trim((string) ($row['question'] ?? '')),
                    'answer' => trim((string) ($row['answer'] ?? '')),
                    'is_active' => filter_var($row['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'position' => $position++,
                ],
            ];
        }

        return $rows;
    }

    /**
     * @return list<int>
     */
    public function removedIds(): array
    {
        return array_map('intval', (array) $this->input('remove', []));
    }
}
