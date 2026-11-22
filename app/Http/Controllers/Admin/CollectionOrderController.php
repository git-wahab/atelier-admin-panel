<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Writes a collection's `position`, either for a run of dragged rows or for
 * one typed number — the products index's arrangement, for the same reason:
 * position is the only field either of these touches.
 */
class CollectionOrderController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'collections' => ['required', 'array', 'min:1'],
            'collections.*' => ['integer', 'exists:collections,id'],
        ]);

        DB::transaction(function () use ($validated) {
            foreach (array_values($validated['collections']) as $position => $id) {
                Collection::query()->whereKey($id)->update(['position' => $position]);
            }
        });

        return back()->with('status', 'Order saved.');
    }

    /** One row's position, typed in, for a move longer than a drag. */
    public function update(Request $request, Collection $collection): RedirectResponse
    {
        $validated = $request->validate([
            'position' => ['required', 'integer', 'min:0', 'max:32767'],
        ]);

        $collection->update($validated);

        return back()->with('status', "“{$collection->name}” moved to position {$validated['position']}.");
    }
}
