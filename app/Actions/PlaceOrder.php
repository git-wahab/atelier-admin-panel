<?php

namespace App\Actions;

use App\Enums\OrderStatus;
use App\Enums\StockAdjustmentReason;
use App\Exceptions\CartConflict;
use App\Models\DiscountCode;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Support\CartLines;
use App\Support\OrderTotals;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turning a cart into an order, atomically.
 *
 * Because payment is deferred there is no reservation to make: no hold table,
 * no expiry, no sweeper for abandoned holds, and no window in which stock is
 * promised but not yet taken. Validate, decrement, insert, commit — one
 * request. If online payment is added later, the reservation problem arrives
 * with it.
 */
class PlaceOrder
{
    /**
     * @param  array<string, mixed>  $customer
     * @return array{order: Order, discountApplied: bool}
     *
     * @throws CartConflict
     */
    public function handle(
        CartLines $cart,
        array $customer,
        ?string $discountCode = null,
        ?string $ipHash = null,
        ?string $userAgent = null,
    ): array {
        return DB::transaction(function () use ($cart, $customer, $discountCode, $ipHash, $userAgent) {
            $variants = $this->lockVariantsFor($cart);

            $this->refuseLinesThatCannotBeBought($cart, $variants);

            $subtotal = collect($cart->all())->sum(
                fn (array $line) => $variants[$line['key']]->resolvedPriceMinor() * $line['qty'],
            );

            $code = $this->lockDiscountCode($discountCode, (int) $subtotal);
            $totals = OrderTotals::compute((int) $subtotal, $code);

            $order = Order::query()->create([
                ...$customer,
                'order_number' => Order::generateOrderNumber(),
                'status' => OrderStatus::AwaitingConfirmation,
                'subtotal_minor' => $totals->subtotalMinor,
                'discount_minor' => $totals->discountMinor,
                'shipping_minor' => $totals->shippingMinor,
                'tax_minor' => $totals->taxMinor,
                'total_minor' => $totals->totalMinor,
                'currency' => (string) Setting::value('currency', 'USD'),
                'discount_code_id' => $code?->getKey(),
                'discount_code' => $code?->code,
                'ip_hash' => $ipHash,
                'user_agent' => $userAgent,
            ]);

            foreach ($cart->all() as $line) {
                $variant = $variants[$line['key']];
                $unit = $variant->resolvedPriceMinor();

                /*
                 * Every line field is a snapshot. Renaming a product or
                 * changing its price next week must not rewrite what this
                 * customer was charged, and with no customer account there is
                 * no second record of the transaction to fall back on.
                 */
                $order->items()->create([
                    'product_variant_id' => $variant->getKey(),
                    'product_slug' => $variant->product->slug,
                    'product_name' => $variant->product->name,
                    'size' => $variant->size,
                    'unit_price_minor' => $unit,
                    'qty' => $line['qty'],
                    'line_total_minor' => $unit * $line['qty'],
                ]);

                /*
                 * Through the model's own method rather than a bare
                 * decrement, so a sale leaves the same audit row every other
                 * stock movement leaves. A count that disagrees with the
                 * shelf has to stay explainable, and "an order took it" is
                 * the most common explanation there is.
                 */
                $variant->adjustStock(
                    -$line['qty'],
                    StockAdjustmentReason::OrderPlaced,
                    order: $order,
                );
            }

            if ($code !== null) {
                $code->increment('times_redeemed');
            }

            return [
                'order' => $order->load('items'),

                /*
                 * False when a code was sent and could not be honoured, so the
                 * storefront can say so without comparing totals itself.
                 */
                'discountApplied' => $discountCode !== null && $code !== null,
            ];
        });
    }

    /**
     * Resolve the cart's slug and size pairs to variant rows, then take them
     * under lock in a fixed order.
     *
     * Two things matter here. The lock is pessimistic because the read and the
     * write must not be separated — checking stock and then locking leaves a
     * gap in which another order takes the last unit. And the rows are locked
     * in id order, because two simultaneous orders containing the same two
     * variants could otherwise grab them in opposite sequences and deadlock.
     *
     * @return Collection<string, ProductVariant>
     */
    private function lockVariantsFor(CartLines $cart): Collection
    {
        $candidateIds = ProductVariant::query()
            ->active()
            ->whereHas('product', fn ($query) => $query->published()->whereIn('slug', $cart->slugs()))
            ->pluck('id');

        return ProductVariant::query()
            ->whereIn('id', $candidateIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->with('product')
            ->get()
            ->keyBy(fn (ProductVariant $variant) => $variant->cartKey());
    }

    /**
     * Every failing line is collected before anything is thrown.
     *
     * A customer with three unavailable lines should be told about all three
     * in one response, rather than fix one and discover the next on the
     * retry — three round trips to learn what one could have said.
     *
     * @param  Collection<string, ProductVariant>  $variants
     *
     * @throws CartConflict
     */
    private function refuseLinesThatCannotBeBought(CartLines $cart, Collection $variants): void
    {
        $problems = [];

        foreach ($cart->all() as $line) {
            $variant = $variants->get($line['key']);

            if ($variant === null) {
                $problems[] = [
                    'slug' => $line['slug'],
                    'size' => $line['size'],
                    'reason' => 'unavailable',
                ];

                continue;
            }

            if ($variant->stock < $line['qty']) {
                $problems[] = [
                    'slug' => $line['slug'],
                    'size' => $line['size'],
                    'reason' => 'insufficient_stock',

                    /*
                     * Sent only here, and only as the number needed to correct
                     * the cart. It is a correction, not an inventory feed.
                     */
                    'available' => $variant->stock,
                ];
            }
        }

        if ($problems !== []) {
            throw new CartConflict($problems);
        }
    }

    /**
     * The authoritative discount check, with the code row locked.
     *
     * Validating a code and incrementing it in two statements lets a code with
     * one use left be claimed by two concurrent orders. The endpoint the cart
     * calls while the visitor types is advisory and can go stale in the
     * seconds before checkout — so if the code has since been exhausted the
     * order still succeeds, at full price, with a flag in the response.
     *
     * A failed discount must never fail an order: losing the sale costs more
     * than honouring the code would have.
     */
    private function lockDiscountCode(?string $code, int $subtotalMinor): ?DiscountCode
    {
        if ($code === null || trim($code) === '') {
            return null;
        }

        $discount = DiscountCode::query()
            ->where('code', strtoupper(trim($code)))
            ->lockForUpdate()
            ->first();

        if ($discount === null || ! $discount->isRedeemableFor($subtotalMinor)) {
            return null;
        }

        return $discount;
    }
}
