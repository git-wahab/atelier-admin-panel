<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * An invitation: a name and an address, and nothing else.
 *
 * No password field, deliberately. The invitation emails a link, so the one
 * person who ever knows the password is the one it belongs to — an admin who
 * types a colleague's first password knows it too, and usually by email.
 */
class StaffRequest extends FormRequest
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
     * The address is lowercased before the rules run, not after.
     *
     * Sign-in looks the address up with an exact match, so an account stored
     * as `Ada@example.com` cannot be signed in to by typing it in lower case —
     * which is how everybody types it. Doing it here rather than on save also
     * means `unique` tests the address as it will be stored.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => Str::lower(trim((string) $this->input('email')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'Somebody already has that address. '
                .'If they have left and come back, reactivate their account rather than inviting them again.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'email' => 'email address',
        ];
    }
}
