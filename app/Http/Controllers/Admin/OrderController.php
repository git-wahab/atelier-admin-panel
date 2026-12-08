<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CancellationReason;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Support\OrderIndexQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    /** The panel's usual page size; only the catalogue departs from it. */
    private const PER_PAGE = 25;

    public function index(Request $request): View
    {
        $query = new OrderIndexQuery($request);

        return view('admin.orders.index', [
            'orders' => $query->results(self::PER_PAGE),
            'filters' => $query->filters(),
            'isDefaultView' => $query->isDefaultView(),

            'statuses' => collect(OrderStatus::cases())
                ->mapWithKeys(fn (OrderStatus $status) => [$status->value => $status->label()])
                ->prepend('Every status', OrderIndexQuery::ANY_STATUS)
                ->all(),
        ]);
    }

    /**
     * The screen staff spend the most time in.
     *
     * The timeline is read with its users, and the other orders from the same
     * address are capped: with no customer account that list is the only
     * customer history guest checkout allows, and an address that has ordered
     * fifty times should not push the order itself off the screen.
     */
    public function show(Order $order): View
    {
        $order->load(['items', 'statusEvents.user', 'discountCode']);

        return view('admin.orders.show', [
            'order' => $order,
            'allowed' => $order->allowedTransitions(),
            'reasons' => collect(CancellationReason::cases())
                ->reject(fn (CancellationReason $reason) => $reason === CancellationReason::NoPayment)
                ->mapWithKeys(fn (CancellationReason $reason) => [$reason->value => $reason->label()])
                ->all(),
            'otherOrders' => $order->otherOrdersFromSameEmail()->limit(10)->get(),
        ]);
    }
}
