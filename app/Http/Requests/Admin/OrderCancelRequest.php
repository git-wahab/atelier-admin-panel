<?php

namespace App\Http\Requests\Admin;

use App\Enums\CancellationReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cancelling an order. The reason is required because it is the only record
 * of why an order was cancelled three weeks ago, and because cancelling
 * returns the units to stock — a movement nobody can explain later otherwise.
 */
class OrderCancelRequest extends FormRequest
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
        return [
            'reason' => ['required', Rule::enum(CancellationReason::class)->except(CancellationReason::NoPayment)],
            'cancel_note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['cancel_note' => 'note'];
    }

    public function reason(): CancellationReason
    {
        return CancellationReason::from($this->string('reason')->value());
    }

    public function note(): ?string
    {
        $note = trim((string) $this->input('cancel_note'));

        return $note === '' ? null : $note;
    }
}
