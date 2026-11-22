<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DiscountState;
use App\Enums\DiscountType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DiscountCodeRequest;
use App\Models\DiscountCode;
use App\Support\DiscountIndexQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DiscountCodeController extends Controller
{
    /** The panel's usual page size; only the catalogue departs from it. */
    private const PER_PAGE = 25;

    public function index(Request $request): View
    {
        $query = new DiscountIndexQuery($request);

        return view('admin.discounts.index', [
            'discounts' => $query->results(self::PER_PAGE),
            'filters' => $query->filters(),

            'states' => collect(DiscountState::cases())
                ->mapWithKeys(fn (DiscountState $state) => [$state->value => $state->label()])
                ->prepend('Every code', DiscountIndexQuery::ANY_STATE)
                ->all(),
        ]);
    }

    public function create(): View
    {
        return view('admin.discounts.create', $this->formData(new DiscountCode([
            'type' => DiscountType::Percent,
            'is_active' => true,
            'times_redeemed' => 0,
        ])));
    }

    public function store(DiscountCodeRequest $request): RedirectResponse
    {
        $discount = DiscountCode::query()->create($request->payload());

        return redirect()
            ->route('admin.discounts.edit', $discount)
            ->with('status', "Discount code “{$discount->code}” created.");
    }

    public function edit(DiscountCode $discount): View
    {
        return view('admin.discounts.edit', $this->formData($discount));
    }

    public function update(DiscountCodeRequest $request, DiscountCode $discount): RedirectResponse
    {
        $discount->update($request->payload());

        return back()->with('status', 'Saved.');
    }

    /**
     * A code with redemptions is never deleted: the orders that used it point
     * at it, and removing it would leave them explaining a discount nothing
     * accounts for. Deactivating is what stops a code being used.
     */
    public function destroy(DiscountCode $discount): RedirectResponse
    {
        if ($discount->times_redeemed > 0) {
            return back()->with(
                'error',
                "“{$discount->code}” has been used {$discount->times_redeemed} times, so it cannot be deleted. "
                .'Deactivate it instead: the orders that used it keep pointing at it.',
            );
        }

        $code = $discount->code;
        $discount->delete();

        return redirect()
            ->route('admin.discounts.index')
            ->with('status', "Discount code “{$code}” deleted. No order ever used it, so nothing points at it.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(DiscountCode $discount): array
    {
        return [
            'discount' => $discount,
            'types' => collect(DiscountType::cases())
                ->mapWithKeys(fn (DiscountType $type) => [$type->value => $type->label()])
                ->all(),
        ];
    }
}
