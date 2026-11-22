<?php

namespace App\Support;

use App\Models\DiscountCode;
use App\Models\Setting;

/**
 * Every figure on an order, computed from the lines and the shop's settings.
 *
 * Nothing here is accepted from the client. A client-supplied total is an
 * invitation to buy a hoodie for one cent, so the request carries what was
 * chosen and the server works out what it costs.
 */
class OrderTotals
{
    private function __construct(
        public readonly int $subtotalMinor,
        public readonly int $discountMinor,
        public readonly int $taxMinor,
        public readonly int $shippingMinor,
        public readonly int $totalMinor,
    ) {}

    /**
     * The order the steps run in is itself a set of decisions.
     *
     * The discount applies to the subtotal only — not to shipping, and not
     * after tax, because discounting a tax-inclusive total means the tax
     * remitted no longer matches the tax charged. The percentage is applied
     * once to the whole rather than per line, so the stored subtotal, discount
     * and line totals always reconcile; applying it per line and summing
     * rounds differently. And tax is charged on the discounted amount, which
     * is the usual treatment for a seller-funded discount.
     */
    public static function compute(int $subtotalMinor, ?DiscountCode $code): self
    {
        $discount = $code === null ? 0 : $code->discountFor($subtotalMinor);

        $taxable = $subtotalMinor - $discount;

        $taxRateBp = (int) Setting::value('tax_rate_bp', 0);
        $tax = (int) round($taxable * $taxRateBp / 10000);

        /*
         * An order with no lines is not a thing the endpoint can produce — the
         * validator requires at least one — but charging postage on nothing
         * would be the wrong answer if one ever arrived.
         */
        $shipping = $subtotalMinor === 0 ? 0 : (int) Setting::value('shipping_flat_minor', 0);

        return new self(
            subtotalMinor: $subtotalMinor,
            discountMinor: $discount,
            taxMinor: $tax,
            shippingMinor: $shipping,
            totalMinor: $taxable + $tax + $shipping,
        );
    }
}
