<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\ReconcileCart;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ReconcileCartRequest;
use Illuminate\Http\JsonResponse;

class CartReconcileController extends Controller
{
    /**
     * What the cart page calls on mount.
     *
     * Answers `200` whatever state the cart is in, including one whose every
     * line has been withdrawn. Nothing the caller sent is wrong — a cart going
     * stale is what happens to carts — so there is no failure to report, only
     * an answer to give.
     *
     * A `POST` although it only reads, for the reason the order lookup is one:
     * the cart goes in the body. A query string holding the visitor's cart
     * lands in server logs, proxy logs and `Referer` headers, and it would
     * also defeat the caching that makes the catalogue cheap — every cart is
     * different, so every URL would be a cache miss.
     */
    public function __invoke(ReconcileCartRequest $request, ReconcileCart $reconcile): JsonResponse
    {
        return new JsonResponse([
            'data' => $reconcile->handle(
                cart: $request->cart(),
                discountCode: $request->input('discountCode'),
            ),
        ]);
    }
}
