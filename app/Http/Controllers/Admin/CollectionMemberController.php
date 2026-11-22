<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CollectionMemberRequest;
use App\Models\Collection;
use Illuminate\Http\RedirectResponse;

/**
 * The products in a collection, saved as one ordered set.
 *
 * Membership is edited from both ends — here, and from a product's Placement
 * fieldset — because both are natural depending on what somebody sat down to
 * do. They write the same pivot, so neither end is the authoritative one.
 */
class CollectionMemberController extends Controller
{
    public function __invoke(CollectionMemberRequest $request, Collection $collection): RedirectResponse
    {
        $changes = $collection->products()->sync($request->pivot());

        return back()->with('status', $this->report(
            count($changes['attached']),
            count($changes['detached']),
        ));
    }

    /**
     * What the save did, counted each way rather than netted: one product in
     * and one out is not nothing, and a message saying so would hide the
     * removal.
     *
     * Removing a product drops a pivot row and nothing else, so the sentence
     * that follows says that plainly instead of warning about data nobody
     * lost. It is the same sentence the form shows before the save.
     */
    private function report(int $added, int $removed): string
    {
        $parts = [];

        if ($added > 0) {
            $parts[] = $added.' '.($added === 1 ? 'product' : 'products').' added';
        }

        if ($removed > 0) {
            $parts[] = $removed.' '.($removed === 1 ? 'product' : 'products').' removed';
        }

        if ($parts === []) {
            return 'Members saved.';
        }

        return 'Members saved. '.implode(', ', $parts).'.'
            .($removed > 0
                ? ' Removing takes a product out of this collection only:'
                  .' it stays in the catalogue and in any other collection.'
                : '');
    }
}
