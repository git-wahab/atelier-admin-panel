<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Featuring one product, which is where the homepage's ceiling is enforced.
 *
 * Asking which to drop is the whole point: the alternative is a homepage that
 * silently grows past the layout it was designed for, and nobody notices until
 * it looks wrong in public.
 */
class ProductFeatureController extends Controller
{
    public function store(Request $request, Product $product): RedirectResponse
    {
        if ($product->is_featured) {
            return back();
        }

        $dropping = $request->integer('drop') ?: null;

        if ($dropping === null && Product::featuringWouldExceedLimit()) {
            // Not an error: a question. The index renders the current featured
            // set and asks which one makes way.
            return back()->with('featured_conflict', $product->getKey());
        }

        DB::transaction(function () use ($product, $dropping) {
            if ($dropping !== null) {
                Product::query()->whereKey($dropping)->update(['is_featured' => false]);
            }

            $product->update(['is_featured' => true]);
        });

        return back()->with('status', "“{$product->name}” is now featured on the homepage.");
    }

    public function destroy(Product $product): RedirectResponse
    {
        $product->update(['is_featured' => false]);

        return back()->with('status', "“{$product->name}” is no longer featured.");
    }
}
