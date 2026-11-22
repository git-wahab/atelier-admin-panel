<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CollectionRequest;
use App\Models\Collection;
use App\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class CollectionController extends Controller
{
    /**
     * Not paginated, deliberately: a shop has a handful of collections, and
     * paging a list of six would hide the one thing this screen is for —
     * seeing the running order whole, and dragging it into shape.
     */
    public function index(): View
    {
        return view('admin.collections.index', [
            'collections' => Collection::query()
                ->withCount('products')
                ->orderBy('position')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.collections.create', [
            'collection' => new Collection(['is_active' => true, 'position' => 0]),
        ]);
    }

    public function store(CollectionRequest $request): RedirectResponse
    {
        $collection = Collection::query()->create($request->collectionAttributes());

        return to_route('admin.collections.edit', $collection)
            ->with('status', "Collection “{$collection->name}” created. Add its products below.");
    }

    public function edit(Collection $collection): View
    {
        $collection->load('products');

        return view('admin.collections.edit', [
            'collection' => $collection,

            // Everything not already a member, for the picker. The member rows
            // carry their own names, so the picker need not know about them.
            'available' => Product::query()
                ->whereDoesntHave('collections', fn ($query) => $query->whereKey($collection->getKey()))
                ->orderBy('number')
                ->get(['id', 'number', 'name']),
        ]);
    }

    public function update(CollectionRequest $request, Collection $collection): RedirectResponse
    {
        $collection->update($request->collectionAttributes());

        return back()->with('status', 'Saved.');
    }

    /**
     * Soft delete. The membership rows stay with it, so restoring a collection
     * brings its running order back rather than an empty shell — and no
     * product is touched either way.
     */
    public function destroy(Collection $collection): RedirectResponse
    {
        $collection->delete();

        return to_route('admin.collections.index')
            ->with('status', "Collection “{$collection->name}” deleted. Its products are untouched.");
    }
}
