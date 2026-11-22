<?php

namespace App\Actions;

use App\Support\ShopMailAddresses;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;

/**
 * Sends an internal notification to everybody who can sign in to the panel.
 *
 * One message addressed to all of them rather than one each: staff seeing one
 * another's addresses is not a disclosure — they work together — and a single
 * message keeps the reply threaded for everyone.
 */
class NotifyStaff
{
    /**
     * @return bool Whether anything was queued. False when every account is
     *              deactivated, which is a state the panel allows and a mail
     *              send must not throw on.
     */
    public function handle(Mailable $mail): bool
    {
        $staff = ShopMailAddresses::staff();

        if ($staff->isEmpty()) {
            return false;
        }

        Mail::to($staff)->queue($mail);

        return true;
    }
}
