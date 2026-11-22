<?php

namespace App\Http\Requests\Admin;

use App\Models\Order;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Refunding an order, in whole or in part.
 *
 * Refunding deliberately does not restock: a returned garment may not be
 * resellable, so staff put it back by hand through a stock adjustment.
 */
class OrderRefundRequest extends FormRequest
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
            'amount' => ['required', 'numeric', 'min:0.01'],
            'refund_note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $total = $this->order()->total_minor;

            if ($this->amountMinor() > $total) {
                $validator->errors()->add(
                    'amount',
                    'A refund cannot exceed the order total of '.Money::format($total).'.',
                );
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['refund_note' => 'note'];
    }

    public function amountMinor(): int
    {
        return Money::toMinor($this->input('amount', 0));
    }

    public function note(): ?string
    {
        $note = trim((string) $this->input('refund_note'));

        return $note === '' ? null : $note;
    }

    public function order(): Order
    {
        $order = $this->route('order');

        return $order instanceof Order ? $order : Order::query()->findOrFail($order);
    }
}
