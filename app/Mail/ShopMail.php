<?php

namespace App\Mail;

use App\Support\ShopMailAddresses;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Queue\SerializesModels;

/**
 * What every mail this shop sends has in common.
 *
 * Queued, without exception. A provider timing out must not fail an order
 * that has already taken stock, and nobody should wait on an SMTP handshake
 * to see their confirmation.
 *
 * Each subclass supplies both an HTML and a plain-text view. Order
 * confirmations get forwarded, printed and read in clients that strip HTML,
 * and a confirmation that renders as an empty page is the same as no
 * confirmation at all.
 */
abstract class ShopMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @return array<int, Address>
     */
    protected function replyToAddress(): array
    {
        $address = ShopMailAddresses::replyTo();

        return $address === null ? [] : [new Address($address)];
    }
}
