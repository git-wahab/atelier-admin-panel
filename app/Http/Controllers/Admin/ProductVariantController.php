<?php

namespace App\Http\Controllers\Admin;

use App\Enums\StockAdjustmentReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductVariantRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * A product's sizes, saved as one set.
 *
 * The whole repeating form posts at once, because the rows are read and edited
 * together: a size renamed, a sold-out row deactivated and a delivery counted
 * in are one sitting, not three.
 */
class ProductVariantController extends Controller
{
    public function __invoke(ProductVariantRequest $request, Product $product): RedirectResponse
    {
        $adjusted = DB::transaction(function () use ($request, $product): int {
            /*
             * Removals go first. A size freed here may be taken by a row in the
             * same submission, and the unique (product_id, size) key would
             * refuse it in any other order.
             */
            if ($request->removedIds() !== []) {
                $product->variants()->whereKey($request->removedIds())->delete();
            }

            $adjusted = 0;

            foreach ($request->rows() as $row) {
                $variant = $this->saveRow($product, $row);

                if ($this->applyStock($variant, $row)) {
                    $adjusted++;
                }
            }

            return $adjusted;
        });

        return back()->with('status', $this->report($request, $adjusted));
    }

    /**
     * Everything but stock, which no code outside adjustStock() may write.
     *
     * @param  array{id: ?int, attributes: array<string, mixed>}  $row
     */
    private function saveRow(Product $product, array $row): ProductVariant
    {
        if ($row['id'] !== null) {
            $variant = $product->variants()->findOrFail($row['id']);
            $variant->update($row['attributes']);

            return $variant;
        }

        // A new size opens empty and is then counted in, so its opening stock
        // is an adjustment with a reason like any other.
        return $product->variants()->create($row['attributes'] + ['stock' => 0]);
    }

    /**
     * @param  array{stock: int, reason: ?StockAdjustmentReason, note: ?string}  $row
     * @return bool whether the count moved
     */
    private function applyStock(ProductVariant $variant, array $row): bool
    {
        $delta = $row['stock'] - $variant->stock;

        if ($delta === 0 || $row['reason'] === null) {
            return false;
        }

        $variant->adjustStock(
            delta: $delta,
            reason: $row['reason'],
            by: request()->user(),
            note: $row['note'],
        );

        return true;
    }

    private function report(ProductVariantRequest $request, int $adjusted): string
    {
        $parts = ['Sizes saved.'];

        if ($removed = count($request->removedIds())) {
            $parts[] = $removed === 1
                ? 'One size removed.'
                : "{$removed} sizes removed.";
        }

        if ($adjusted > 0) {
            $parts[] = $adjusted === 1
                ? 'One stock change recorded.'
                : "{$adjusted} stock changes recorded.";
        }

        return implode(' ', $parts);
    }
}
