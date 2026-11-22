<?php

namespace App\Http\Requests\Admin;

use App\Enums\DiscountType;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A discount code's own fields.
 *
 * `times_redeemed` is deliberately absent. It is counted by the order
 * transaction, and a hand-edited counter would stop matching the orders that
 * produced it — which is the one number anybody would check it against.
 */
class DiscountCodeRequest extends FormRequest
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
     * The code is uppercased before the rules run, not after.
     *
     * The model stores it in capitals, so a `unique` rule reading what was
     * typed asks about a row that will never exist: `winter10` passed, and the
     * database's own index threw on the insert a moment later.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $id = $this->route('discount')?->getKey();
        $percent = $this->type() === DiscountType::Percent;

        return [
            'code' => [
                'required', 'string', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique('discount_codes', 'code')->ignore($id),
            ],
            'type' => ['required', Rule::enum(DiscountType::class)],

            /*
             * One field, two meanings: a percentage is a whole number of
             * percent, a fixed amount is money. The column holds an integer
             * either way, so nothing but `type` says which this is.
             */
            'value' => $percent
                ? ['required', 'integer', 'min:1', 'max:100']
                : ['required', 'numeric', 'min:0.01', 'max:999999.99'],

            'min_subtotal' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'max_redemptions' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'A code may contain only letters, numbers, dots, dashes and underscores.',
            'ends_at.after' => 'The end must come after the start, or the code is never usable.',
            'value.max' => $this->type() === DiscountType::Percent
                ? 'A percentage off cannot be more than 100.'
                : 'That is more than any order could be worth.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'min_subtotal' => 'minimum subtotal',
            'max_redemptions' => 'redemption limit',
            'starts_at' => 'start',
            'ends_at' => 'end',
        ];
    }

    public function type(): DiscountType
    {
        return DiscountType::tryFrom((string) $this->input('type')) ?? DiscountType::Percent;
    }

    /**
     * The row to write. The typed value becomes whichever integer its type
     * means, in the one place that conversion happens.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $minimum = $this->input('min_subtotal');

        return [
            'code' => $this->string('code')->toString(),
            'type' => $this->type(),
            'value' => $this->type() === DiscountType::Percent
                ? (int) $this->input('value')
                : Money::toMinor($this->input('value')),
            'min_subtotal_minor' => $minimum === null || $minimum === ''
                ? null
                : Money::toMinor($minimum),
            'max_redemptions' => $this->input('max_redemptions') === null || $this->input('max_redemptions') === ''
                ? null
                : (int) $this->input('max_redemptions'),
            'starts_at' => $this->input('starts_at') ?: null,
            'ends_at' => $this->input('ends_at') ?: null,
            'is_active' => $this->boolean('is_active'),
        ];
    }
}
