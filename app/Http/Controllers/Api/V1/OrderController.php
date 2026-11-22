<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\NotifyStaff;
use App\Actions\PlaceOrder;
use App\Actions\SendOrderConfirmation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Mail\NewOrderForStaff;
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
    public function store(
        StoreOrderRequest $request,
        PlaceOrder $placeOrder,
        SendOrderConfirmation $confirm,
        NotifyStaff $notifyStaff,
    ): JsonResponse {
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

        /*
         * After the transaction, never inside it. A mail queued from within
         * would be dispatched for an order that a later rollback erased, and
         * the customer would hold a confirmation for something that does not
         * exist.
         */
        $confirm->handle($order);
        $notifyStaff->handle(new NewOrderForStaff($order));

        return new JsonResponse([
            'data' => (new OrderResource($order, discountApplied: $applied))->resolve($request),
        ], 201);
    }
}
