<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class OrderLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Both halves of the credential are normalised the way they were stored:
     * numbers uppercase, addresses lowercase. A customer reading their number
     * off a confirmation email in lowercase is not getting a 404 for it.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'orderNumber' => is_string($this->input('orderNumber'))
                ? strtoupper(trim($this->input('orderNumber')))
                : $this->input('orderNumber'),
            'email' => is_string($this->input('email'))
                ? strtolower(trim($this->input('email')))
                : $this->input('email'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'orderNumber' => ['required', 'string', 'max:20'],
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
        ];
    }
}
