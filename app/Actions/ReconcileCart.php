<?php

namespace App\Actions;

use App\Enums\DiscountFailureReason;
use App\Models\DiscountCode;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Support\CartLines;
use App\Support\OrderTotals;
use Illuminate\Support\Collection;

/**
 * What a saved cart is worth, and what is still in it, right now.
 *
 * `localStorage` holds `{ slug, size, qty }` and nothing else, so a cart that
 * has been sitting for a week can name a product that was withdrawn, a size
 * that was discontinued, or a quantity that is no longer on the shelf. Without
 * this the storefront has two options, and both are bad: fetch every product
 * the cart mentions one request at a time, or send the cart to checkout and
 * learn the answer from a 409.
 *
 * Read-only and advisory. It locks nothing, increments nothing and reserves
 * nothing, so its answer can still go stale in the seconds before checkout —
 * `PlaceOrder` remains the authority. What it removes is the *routine* 409:
 * the cart arrives at checkout already corrected.
 */
class ReconcileCart
{
    /**
     * @return array<string, mixed>
     */
    public function handle(CartLines $cart, ?string $discountCode = null): array
    {
        $products = $this->resolveProductsFor($cart);

        $lines = collect($cart->all())
            ->map(fn (array $line) => $this->reconcile($line, $products->get($line['slug'])))
            ->values();

        /*
         * Summed over what can actually be bought, not over what was asked
         * for. A cart holding ten of a size with three left is worth three,
         * and a total computed from the asked-for ten would be a figure the
         * customer is never charged.
         */
        $subtotal = (int) $lines->sum(fn (array $line) => (int) $line['lineTotal']);

        $code = $this->advisoryDiscount($discountCode, $subtotal);
        $totals = OrderTotals::compute($subtotal, $code['model']);

        return [
            'lines' => $lines->all(),

            /*
             * True only when checkout would succeed exactly as the cart
             * stands. Anything else — a withdrawn product, a capped quantity —
             * means the cart has to change first, and the storefront should
             * not offer the button until it has.
             */
            'payable' => $lines->isNotEmpty()
                && $lines->every(fn (array $line) => $line['status'] === 'ok'),

            'discount' => $code['payload'],

            'totals' => [
                'subtotal' => $totals->subtotalMinor,
                'discount' => $totals->discountMinor,
                'shipping' => $totals->shippingMinor,
                'tax' => $totals->taxMinor,
                'total' => $totals->totalMinor,
                'currency' => (string) Setting::value('currency', 'USD'),
            ],
        ];
    }

    /**
     * Products the cart names that are still on sale, with everything a cart
     * row renders and everything a size switcher needs.
     *
     * One query for the lot. Eager-loading the variants and the hoodie image
     * is what makes this endpoint worth having: the whole point is that the
     * storefront stops issuing a request per slug.
     *
     * The parent is then set back onto each variant by hand. A variant reached
     * through `activeVariants` has no `product` loaded, and
     * `resolvedPriceMinor()` reads `$this->product->price_minor` whenever the
     * variant has no override of its own — so without this the endpoint would
     * lazy-load the product once per cart line, which is the fan-out it exists
     * to replace. It is already in memory; this just says so.
     *
     * @return Collection<string, Product>
     */
    private function resolveProductsFor(CartLines $cart): Collection
    {
        return Product::query()
            ->published()
            ->whereIn('slug', $cart->slugs())
            ->with(['activeVariants', 'hoodieImage'])
            ->get()
            ->each(fn (Product $product) => $product->activeVariants->each(
                fn (ProductVariant $variant) => $variant->setRelation('product', $product),
            ))
            ->keyBy('slug');
    }

    /**
     * One line, against the product it names.
     *
     * The four outcomes are deliberately finer-grained than the two a 409
     * reports. At checkout a withdrawn product and a discontinued size need
     * the same remedy — drop the line — so `PlaceOrder` collapses both to
     * `unavailable`. Here the remedies differ: a discontinued size can be
     * swapped for another on the same product, and the visitor should be told
     * which of the two happened rather than watch a row disappear.
     *
     * @param  array{slug: string, size: string, qty: int, key: string}  $line
     * @return array<string, mixed>
     */
    private function reconcile(array $line, ?Product $product): array
    {
        $shape = [
            'slug' => $line['slug'],
            'size' => $line['size'],
            'qty' => $line['qty'],
            'buyableQty' => 0,
            'status' => 'gone',
            'available' => null,
            'name' => $product?->name,
            'image' => $this->image($product),

            /*
             * The product's current sizes, so a line whose own size has gone
             * can offer the alternatives without a second request. Empty for a
             * product that is no longer on sale, which has none to offer.
             */
            'sizes' => $product === null
                ? []
                : $product->activeVariants->pluck('size')->values()->all(),

            'unitPrice' => null,
            'lineTotal' => 0,
        ];

        if ($product === null) {
            return $shape;
        }

        $variant = $product->activeVariants->firstWhere('size', $line['size']);

        if ($variant === null) {
            return [...$shape, 'status' => 'unavailable'];
        }

        $unit = $variant->resolvedPriceMinor();

        /*
         * Floored once, and used for both the figure reported and the figure
         * charged. Neither `adjustStock` nor the variant form can write a
         * negative count, so this is for the corrupt row rather than the
         * ordinary one — but a shopper must never read "only -3 left", and a
         * floor applied to one of these two and not the other is a floor
         * somebody will remove from the wrong one later.
         */
        $onHand = max(0, $variant->stock);
        $buyable = min($line['qty'], $onHand);

        return [
            ...$shape,
            'status' => $buyable < $line['qty'] ? 'insufficient_stock' : 'ok',

            /*
             * The stock figure is sent only when the line is short of what was
             * asked for, and then only as the number needed to correct it —
             * the same rule the 409 follows. A line that can be bought in full
             * reports nothing, so this is never an inventory feed for anything
             * actually in stock.
             */
            'available' => $buyable < $line['qty'] ? $onHand : null,

            'buyableQty' => $buyable,
            'unitPrice' => $unit,
            'lineTotal' => $unit * $buyable,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function image(?Product $product): ?array
    {
        $image = $product?->hoodieImage;

        if ($image === null) {
            return null;
        }

        return [
            'src' => $image->url(),
            'alt' => $image->alt,
            'width' => $image->width,
            'height' => $image->height,
        ];
    }

    /**
     * The same advisory check `POST /discounts/validate` performs, against the
     * reconciled subtotal rather than one the caller supplied.
     *
     * Deliberately the unlocked path: this endpoint promises nothing and
     * redeems nothing. A code that passes here can still be exhausted by the
     * time the order lands, which `PlaceOrder` handles by placing the order at
     * full price rather than failing it.
     *
     * @return array{model: ?DiscountCode, payload: ?array<string, mixed>}
     */
    private function advisoryDiscount(?string $code, int $subtotalMinor): array
    {
        if ($code === null || trim($code) === '') {
            return ['model' => null, 'payload' => null];
        }

        $discount = DiscountCode::findByCode($code);
        $failure = $discount === null
            ? DiscountFailureReason::NotFound
            : $discount->failureFor($subtotalMinor);

        if ($failure !== null) {
            return ['model' => null, 'payload' => [
                'valid' => false,
                'reason' => $failure->value,
                'message' => $failure->message($discount?->min_subtotal_minor),
            ]];
        }

        return ['model' => $discount, 'payload' => [
            'valid' => true,
            'code' => $discount->code,
            'type' => $discount->type->value,
            'discount' => $discount->discountFor($subtotalMinor),
            'message' => $discount->describeValue().' applied',
        ]];
    }
}
