<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductRequest;
use App\Models\Collection;
use App\Models\Product;
use App\Support\ProductIndexQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    /**
     * Products are paginated at 50 rather than the panel's usual 25: the rows
     * are short and the whole point of this screen is seeing the catalogue's
     * shape at a glance.
     */
    private const PER_PAGE = 50;

    public function index(Request $request): View
    {
        $query = new ProductIndexQuery($request);

        return view('admin.products.index', [
            'products' => $query->results(self::PER_PAGE),
            'collections' => Collection::query()->orderBy('name')->get(),
            'filters' => $query->filters(),
            'sort' => $query->sort(),
            'direction' => $query->direction(),

            // Dragging the third row of a filtered or re-sorted list has no
            // defined meaning, so the handle is withheld rather than left to
            // do something arbitrary.
            'reorderable' => $query->isReorderable(),
            'featuredLimit' => Product::featuredLimit(),
            'featuredCount' => Product::query()->featured()->count(),

            // Only read when the ceiling has actually been reached and the
            // screen has to ask which featured product makes way.
            'featuredProducts' => $request->session()->has('featured_conflict')
                ? Product::query()->featured()->orderBy('name')->get()
                : collect(),
            'wantedFeature' => Product::query()->find($request->session()->get('featured_conflict')),
        ]);
    }

    public function create(): View
    {
        return view('admin.products.create', [
            'product' => new Product(['is_active' => true, 'position' => 0]),
            'collections' => Collection::query()->orderBy('name')->get(),
            'relatable' => Product::query()->orderBy('name')->get(),
        ]);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $product = DB::transaction(function () use ($request) {
            $product = Product::query()->create($request->productAttributes());
            $this->syncPlacement($product, $request);

            return $product;
        });

        return to_route('admin.products.edit', $product)
            ->with('status', "Product “{$product->name}” created. Add its sizes and images below.");
    }

    public function edit(Product $product): View
    {
        $product->load(['variants', 'images', 'collections', 'related']);

        return view('admin.products.edit', [
            'product' => $product,
            'collections' => Collection::query()->orderBy('name')->get(),

            // A product may not be related to itself, so it is not offered.
            'relatable' => Product::query()
                ->whereKeyNot($product->getKey())
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        DB::transaction(function () use ($request, $product) {
            $product->update($request->productAttributes());
            $this->syncPlacement($product, $request);
        });

        return back()->with('status', 'Saved.');
    }

    /**
     * Soft delete only. A product with orders against it must keep existing,
     * or an order's history stops making sense.
     */
    public function destroy(Product $product): RedirectResponse
    {
        $product->delete();

        return to_route('admin.products.index')
            ->with('status', "Product “{$product->name}” deleted. Its orders keep their history.");
    }

    /**
     * Collection membership and related products, both ordered pivots.
     */
    private function syncPlacement(Product $product, ProductRequest $request): void
    {
        $product->collections()->sync($this->collectionPivot($product, $request->collectionIds()));
        $product->related()->sync($request->relatedPivot($product));
    }

    /**
     * Membership written from the product's end, without touching the running
     * order each collection keeps.
     *
     * `collection_product.position` is the product's rank inside one
     * collection, and only that collection's own screen can set it. A product
     * already in a collection stays exactly where it was put; one joining goes
     * to the end rather than to an index derived from this form, which would
     * stamp a name-ordered number over an order somebody arranged by hand.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array{position: int}>
     */
    private function collectionPivot(Product $product, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $held = $product->collections()
            ->pluck('collection_product.position', 'collections.id');

        $last = DB::table('collection_product')
            ->whereIn('collection_id', $ids)
            ->groupBy('collection_id')
            ->selectRaw('collection_id, max(position) as last_position')
            ->pluck('last_position', 'collection_id');

        $pivot = [];

        foreach ($ids as $id) {
            $pivot[$id] = [
                'position' => (int) ($held[$id] ?? ((int) ($last[$id] ?? -1)) + 1),
            ];
        }

        return $pivot;
    }
}
