<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\PlaceOrder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Support\ClientFingerprint;
use Illuminate\Http\JsonResponse;

class OrderController extends Controller
{
    /**
     * A stock conflict leaves here as a `CartConflict`, which renders as 409
     * with a line-by-line body. It is not a validation failure: nothing the
     * customer typed is wrong, and the same request would have succeeded a
     * minute earlier.
     */
    public function store(StoreOrderRequest $request, PlaceOrder $placeOrder): JsonResponse
    {
        ['order' => $order, 'discountApplied' => $applied] = $placeOrder->handle(
            cart: $request->cart(),
            customer: $request->customer(),
            discountCode: $request->input('discountCode'),

            /*
             * Hashed, never stored raw. Enough to recognise a flood of orders
             * from one source after the fact; not enough to be a record of
             * where a customer was sitting.
             */
            ipHash: ClientFingerprint::hash($request),
            userAgent: substr((string) $request->userAgent(), 0, 500),
        );

        return new JsonResponse([
            'data' => (new OrderResource($order, discountApplied: $applied))->resolve($request),
        ], 201);
    }
}
