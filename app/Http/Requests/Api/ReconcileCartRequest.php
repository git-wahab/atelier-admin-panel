<?php

namespace App\Http\Requests\Api;

use App\Support\CartLines;
use Illuminate\Foundation\Http\FormRequest;

class ReconcileCartRequest extends FormRequest
{
    private ?CartLines $cart = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Duplicate lines are summed first, as they are at checkout, so the
     * reconciled cart and the order the storefront goes on to place agree
     * about how many lines there are and what is on each of them.
     */
    protected function prepareForValidation(): void
    {
        $this->cart = CartLines::fromRequest((array) $this->input('items', []));

        $this->merge(['items' => $this->cart->all()]);
    }

    /**
     * Shape only.
     *
     * Deliberately no `exists` rule on the slug and no check that the size
     * belongs to the product — the two rules `StoreOrderRequest` does carry.
     * Reporting a withdrawn product as a validation failure would defeat the
     * endpoint: a stale cart is the normal input here, and naming something
     * that no longer exists is the question being asked, not a malformed
     * request. Those lines come back as `gone` or `unavailable`.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /* The caps `StoreOrderRequest` uses, so a cart that reconciles is
             * a cart that can be submitted. */
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.slug' => ['required', 'string', 'max:120'],
            'items.*.size' => ['required', 'string', 'max:40'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:10'],

            'discountCode' => ['nullable', 'string', 'max:40'],
        ];
    }

    public function cart(): CartLines
    {
        return $this->cart ??= CartLines::fromRequest((array) $this->input('items', []));
    }
}
