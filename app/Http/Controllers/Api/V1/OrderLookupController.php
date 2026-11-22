<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\OrderLookupRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Http\JsonResponse;

class OrderLookupController extends Controller
{
    /**
     * A POST although it only reads.
     *
     * The request carries an email address, and a query string lands in server
     * logs, proxy logs and `Referer` headers. Personal data does not belong in
     * a URL.
     */
    public function __invoke(OrderLookupRequest $request): JsonResponse
    {
        $order = Order::query()
            ->where('order_number', $request->string('orderNumber')->toString())
            ->where('email', $request->string('email')->toString())
            ->with('items')
            ->first();

        /*
         * One message for every cause: wrong number, wrong email, or both.
         *
         * Distinguishing them turns this endpoint into an oracle — "wrong
         * email" confirms the order number exists, which is precisely the
         * signal somebody enumerating numbers is looking for.
         */
        if ($order === null) {
            return new JsonResponse([
                'message' => 'We could not find an order with that number and email address.',
            ], 404);
        }

        return new JsonResponse([
            'data' => (new OrderResource($order))->resolve($request),
        ]);
    }
}
