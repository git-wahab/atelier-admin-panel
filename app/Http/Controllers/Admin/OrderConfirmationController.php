<?php

namespace App\Http\Controllers\Admin;

use App\Actions\SendOrderConfirmation;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;

/**
 * Sends the customer their confirmation again.
 *
 * This exists because "I never got a confirmation" is the single most common
 * support request a guest-checkout shop receives, and with no account to log
 * into there is nothing else the customer can be pointed at: the email is the
 * receipt, the order number and the payment instructions all at once.
 */
class OrderConfirmationController extends Controller
{
    public function __invoke(Order $order, SendOrderConfirmation $confirmation): RedirectResponse
    {
        /*
         * Forced past the guard that stops the automatic send repeating.
         * Sending again is the entire reason somebody pressed this.
         */
        $confirmation->handle($order, force: true);

        return back()->with('status', "Confirmation resent to {$order->email}.");
    }
}
