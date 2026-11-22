<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Writes `position`, either for a run of dragged rows or for one typed number.
 *
 * Kept apart from the product form because position is the only field either
 * of these touches: routing a single number through the full form request
 * would demand every other field alongside it.
 */
class ProductOrderController extends Controller
{
    /**
     * The screen only offers dragging while the list is unfiltered and in
     * position order, but that is the screen's decision. This validates the
     * ids it is given rather than trusting them.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'products' => ['required', 'array', 'min:1'],
            'products.*' => ['integer', 'exists:products,id'],
        ]);

        DB::transaction(function () use ($validated) {
            foreach (array_values($validated['products']) as $position => $id) {
                Product::query()->whereKey($id)->update(['position' => $position]);
            }
        });

        return back()->with('status', 'Order saved.');
    }

    /** One row's position, typed in, for a move longer than a drag. */
    public function update(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'position' => ['required', 'integer', 'min:0', 'max:32767'],
        ]);

        $product->update($validated);

        return back()->with('status', "“{$product->name}” moved to position {$validated['position']}.");
    }
}
