<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class ContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The fields the storefront's existing form already sends, so `ContactForm`
     * needs only a changed URL — which is also why the honeypot below is
     * optional rather than required. A form that must send a new field is a
     * form that has to be changed before this endpoint will accept it.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'topic' => ['required', 'string', 'max:160'],
            'order' => ['nullable', 'string', 'max:40'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'website' => ['nullable', 'string', 'max:255'],
        ];
    }
}
