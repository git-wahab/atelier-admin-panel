<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\IllegalOrderTransition;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OrderCancelRequest;
use App\Http\Requests\Admin\OrderRefundRequest;
use App\Http\Requests\Admin\OrderShipRequest;
use App\Models\Order;
use App\Support\Money;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The order status changes staff make by hand.
 *
 * One method per change rather than one endpoint taking the target status:
 * each carries different fields and a different consequence — shipping needs
 * tracking, cancelling restocks, refunding does not — and folding them into
 * one handler is how a refund ends up able to do what only a cancellation
 * should.
 *
 * Every one goes through the model's `transitionTo`, which rejects an illegal
 * move. The buttons on the screen only hide what is not allowed; this is what
 * prevents it.
 */
class OrderTransitionController extends Controller
{
    public function confirm(Request $request, Order $order): RedirectResponse
    {
        return $this->attempt(
            $order,
            fn () => $order->confirm($request->user()),
            'Order confirmed.',
        );
    }

    public function ship(OrderShipRequest $request, Order $order): RedirectResponse
    {
        return $this->attempt(
            $order,
            fn () => $order->markShipped($request->carrier(), $request->trackingNumber(), $request->user()),
            "Marked shipped with {$request->carrier()}, tracking {$request->trackingNumber()}.",
        );
    }

    public function deliver(Request $request, Order $order): RedirectResponse
    {
        return $this->attempt(
            $order,
            fn () => $order->markDelivered($request->user()),
            'Marked delivered.',
        );
    }

    public function cancel(OrderCancelRequest $request, Order $order): RedirectResponse
    {
        return $this->attempt(
            $order,
            fn () => $order->cancel($request->reason(), $request->user(), $request->note()),
            'Cancelled. Its units are back in stock.',
        );
    }

    public function refund(OrderRefundRequest $request, Order $order): RedirectResponse
    {
        $amount = $request->amountMinor();

        return $this->attempt(
            $order,
            fn () => $order->refund($amount, $request->user(), $request->note()),
            'Refunded '.Money::format($amount).'. Nothing was restocked: put a returned garment '
                .'back through a stock adjustment once you have seen it.',
        );
    }

    /**
     * Runs a transition and reports it. An illegal move is a message rather
     * than a crash: two people on the same order, or a second click on a slow
     * save, both arrive here and neither is a fault worth a 500.
     *
     * @param  Closure(): mixed  $transition
     */
    private function attempt(Order $order, Closure $transition, string $success): RedirectResponse
    {
        try {
            $transition();
        } catch (IllegalOrderTransition $exception) {
            return back()->with('error', sprintf(
                'This order is %s, so it cannot be marked %s. Somebody may have changed it while this screen was open.',
                $exception->from->label(),
                $exception->to->label(),
            ));
        }

        return back()->with('status', $success);
    }
}
