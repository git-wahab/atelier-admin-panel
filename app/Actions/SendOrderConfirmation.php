<?php

namespace App\Actions;

use App\Mail\OrderConfirmation;
use App\Models\Order;
use Illuminate\Support\Facades\Mail;

/**
 * The customer's copy of their own order.
 *
 * One action for both paths — the automatic send at checkout and the resend
 * button on the order screen — because they must produce exactly the same
 * message. A resend that differs from the original is a support call about
 * which one is right.
 */
class SendOrderConfirmation
{
    /**
     * @param  bool  $force  Set by the resend action. Sending again is the
     *                       whole point of pressing it, so it steps over the
     *                       guard that stops the automatic path repeating.
     * @return bool Whether anything was queued.
     */
    public function handle(Order $order, bool $force = false): bool
    {
        if (! $force && $order->hasSentOrderEmail()) {
            return false;
        }

        Mail::to($order->email)->queue(new OrderConfirmation($order->loadMissing('items')));

        $order->recordConfirmationSent();

        return true;
    }
}
