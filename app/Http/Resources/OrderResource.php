<?php

namespace App\Http\Resources;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the thank-you page and the order-lookup page both render.
 *
 * One shape for both endpoints rather than two: the storefront types this
 * once, and a visitor who looks their order up a week later sees the same
 * figures in the same places as the page that confirmed it.
 *
 * Nothing here is taken from the request. Every amount was recomputed on the
 * server, and the line fields are the snapshot written at purchase, so editing
 * a product's name or price afterwards cannot rewrite what somebody paid.
 *
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @param  bool|null  $discountApplied  Overrides the stored answer for the
     *                                      one case the row cannot express: a
     *                                      code was sent with the order and
     *                                      could not be honoured.
     */
    public function __construct(Order $resource, private readonly ?bool $discountApplied = null)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'orderNumber' => $this->order_number,
            'status' => $this->status->value,
            'email' => $this->email,

            'subtotal' => $this->subtotal_minor,
            'discount' => $this->discount_minor,
            'shipping' => $this->shipping_minor,
            'tax' => $this->tax_minor,
            'total' => $this->total_minor,
            'currency' => $this->currency ?? (string) Setting::value('currency', 'USD'),

            /*
             * So the storefront can say a code was not applied without
             * comparing totals itself and guessing why they differ.
             */
            'discountApplied' => $this->discountApplied ?? ($this->discount_code !== null),
            'discountCode' => $this->discount_code,

            'items' => $this->items->map(fn (OrderItem $item) => [
                'slug' => $item->product_slug,
                'name' => $item->product_name,
                'size' => $item->size,
                'qty' => $item->qty,
                'unitPrice' => $item->unit_price_minor,
                'lineTotal' => $item->line_total_minor,
            ])->values()->all(),

            /*
             * Without online payment, a thank-you page that says nothing about
             * paying reads as a broken checkout. This is the setting that
             * tells the visitor what happens next.
             */
            'paymentInstructions' => (string) Setting::value('payment_instructions', ''),

            /*
             * Always present, null until the parcel moves. A key that appears
             * only sometimes is a key the storefront has to guard every time
             * it reads it.
             */
            'shippedAt' => $this->shipped_at?->toIso8601ZuluString(),
            'trackingCarrier' => $this->tracking_carrier,
            'trackingNumber' => $this->tracking_number,

            'createdAt' => $this->created_at->toIso8601ZuluString(),
        ];
    }
}
