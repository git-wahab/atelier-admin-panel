<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class ValidateDiscountRequest extends FormRequest
{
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
            'code' => ['required', 'string', 'max:40'],

            /*
             * Sent so the minimum-spend rule can be checked, and used for that
             * calculation only. It is never trusted at order time, where the
             * subtotal is recomputed from the lines under lock.
             */
            'subtotal' => ['required', 'integer', 'min:0'],
        ];
    }
}
