<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Marking an order shipped. Both fields are required for the reason the model
 * enforces them: a shipped order with no tracking is unanswerable when the
 * customer asks where their parcel is.
 */
class OrderShipRequest extends FormRequest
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
            'tracking_carrier' => ['required', 'string', 'max:80'],
            'tracking_number' => ['required', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'tracking_carrier' => 'carrier',
            'tracking_number' => 'tracking number',
        ];
    }

    public function carrier(): string
    {
        return trim($this->string('tracking_carrier')->value());
    }

    public function trackingNumber(): string
    {
        return trim($this->string('tracking_number')->value());
    }
}
