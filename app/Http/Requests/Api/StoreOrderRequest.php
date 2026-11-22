<?php

namespace App\Http\Requests\Api;

use App\Models\Product;
use App\Support\CartLines;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreOrderRequest extends FormRequest
{
    private ?CartLines $cart = null;

    /**
     * The public API authenticates nobody, so there is nothing to authorise.
     * What protects this endpoint is the rate limiter, the origin allowlist
     * and the fact that no amount is accepted from the caller.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Duplicate lines are summed before anything is validated, and the email
     * is lower-cased before it is stored, so the address on the order matches
     * the one typed into the lookup form later.
     */
    protected function prepareForValidation(): void
    {
        $this->cart = CartLines::fromRequest((array) $this->input('items', []));

        $this->merge([
            'items' => $this->cart->all(),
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
            /*
             * Twenty lines and ten of each. Not a business rule so much as a
             * ceiling: an unbounded cart is an unbounded transaction, holding
             * row locks for as long as the request takes to build.
             */
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.slug' => [
                'required',
                'string',
                Rule::exists(Product::class, 'slug')->where('is_active', true),
            ],
            'items.*.size' => ['required', 'string', 'max:40'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:10'],

            'email' => ['required', 'string', 'max:190', $this->emailRule()],
            'firstName' => ['required', 'string', 'max:80'],
            'lastName' => ['required', 'string', 'max:80'],
            'address1' => ['required', 'string', 'max:190'],
            'address2' => ['nullable', 'string', 'max:190'],
            'city' => ['required', 'string', 'max:120'],
            'postcode' => ['required', 'string', 'max:32'],
            'country' => ['required', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:40'],
            'discountCode' => ['nullable', 'string', 'max:40'],
            'customerNote' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * An address that cannot receive mail is an order nobody can be told
     * about, and the confirmation is the only thing that tells this customer
     * how to pay.
     *
     * The lookup is switched off under test, where it would turn every
     * assertion into a network call and the suite would fail offline.
     */
    private function emailRule(): string
    {
        return config('app.verify_email_dns') ? 'email:rfc,dns' : 'email:rfc';
    }

    /**
     * A size is only meaningful against the product on the same line, which no
     * single-field rule can express.
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['items', 'items.*.slug', 'items.*.size'])) {
                return;
            }

            foreach ($this->cart()->all() as $index => $line) {
                $exists = Product::query()
                    ->published()
                    ->where('slug', $line['slug'])
                    ->whereHas('activeVariants', fn ($query) => $query->where('size', $line['size']))
                    ->exists();

                if (! $exists) {
                    $validator->errors()->add(
                        "items.{$index}.size",
                        'That size is not available for this design.',
                    );
                }
            }
        }];
    }

    public function cart(): CartLines
    {
        return $this->cart ??= CartLines::fromRequest((array) $this->input('items', []));
    }

    /**
     * The customer's details under the column names the orders table uses.
     * The API speaks camelCase because the storefront does; the database does
     * not have to hear about it.
     *
     * @return array<string, mixed>
     */
    public function customer(): array
    {
        return [
            'email' => $this->string('email')->toString(),
            'first_name' => $this->string('firstName')->toString(),
            'last_name' => $this->string('lastName')->toString(),
            'address_line1' => $this->string('address1')->toString(),
            'address_line2' => $this->input('address2'),
            'city' => $this->string('city')->toString(),
            'postcode' => $this->string('postcode')->toString(),
            'country' => $this->string('country')->toString(),
            'phone' => $this->input('phone'),
            'customer_note' => $this->input('customerNote'),
        ];
    }
}
