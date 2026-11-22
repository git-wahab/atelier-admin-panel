<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductBulkRequest;
use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class ProductBulkController extends Controller
{
    public function __invoke(ProductBulkRequest $request): RedirectResponse
    {
        $ids = $request->input('products');
        $action = $request->input('action');

        if ($action === 'feature' && ($refusal = $this->wouldPassTheCeiling($ids)) !== null) {
            return back()->with('error', $refusal);
        }

        $affected = DB::transaction(fn () => $this->apply($action, $ids, $request->integer('collection')));

        return back()->with('status', $this->report($action, $affected));
    }

    /**
     * Featuring in bulk has no sensible "which one would you drop?" — the
     * question would have to be asked several times over. So it refuses, and
     * says what to do instead.
     *
     * @param  array<int, int>  $ids
     */
    private function wouldPassTheCeiling(array $ids): ?string
    {
        $limit = Product::featuredLimit();

        $after = Product::query()->featured()->count()
            + Product::query()->whereKey($ids)->where('is_featured', false)->count();

        if ($after <= $limit) {
            return null;
        }

        return "Featuring these would put {$after} products on the homepage, which holds {$limit}. "
            .'Feature them one at a time to choose what to drop, or raise the limit in Settings.';
    }

    /**
     * @param  array<int, int>  $ids
     */
    private function apply(string $action, array $ids, ?int $collection): int
    {
        $products = Product::query()->whereKey($ids)->get();

        return match ($action) {
            'activate' => Product::query()->whereKey($ids)->update(['is_active' => true]),
            'deactivate' => Product::query()->whereKey($ids)->update(['is_active' => false]),
            'feature' => Product::query()->whereKey($ids)->update(['is_featured' => true]),
            'unfeature' => Product::query()->whereKey($ids)->update(['is_featured' => false]),
            'add_to_collection' => $this->addToCollection($products, $collection),
            'remove_from_collection' => $this->removeFromCollection($products, $collection),
        };
    }

    /**
     * @param  Collection<int, Product>  $products
     */
    private function addToCollection($products, int $collection): int
    {
        foreach ($products as $product) {
            // syncWithoutDetaching leaves a product's other collections alone,
            // and adding one it is already in is a no-op rather than an error.
            $product->collections()->syncWithoutDetaching([$collection => ['position' => 0]]);
        }

        return $products->count();
    }

    /**
     * @param  Collection<int, Product>  $products
     */
    private function removeFromCollection($products, int $collection): int
    {
        foreach ($products as $product) {
            $product->collections()->detach($collection);
        }

        return $products->count();
    }

    private function report(string $action, int $affected): string
    {
        $products = $affected === 1 ? '1 product' : "{$affected} products";

        return match ($action) {
            'activate' => "{$products} activated.",
            'deactivate' => "{$products} deactivated.",
            'feature' => "{$products} featured.",
            'unfeature' => "{$products} no longer featured.",
            'add_to_collection' => "{$products} added to the collection.",
            'remove_from_collection' => "{$products} removed from the collection.",
        };
    }
}
