<?php

namespace App\Mail;

use App\Models\Order;
use App\Models\Setting;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The only record a customer has.
 *
 * With no account to log into, this message is the receipt, the reference and
 * the instructions in one. Everything it needs is written into it rather than
 * linked, because a link is useless to somebody reading a printout.
 */
class OrderConfirmation extends ShopMail
{
    public function __construct(public readonly Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            /*
             * The number is in the subject because that is what somebody
             * types into their mail search three weeks later, when they want
             * to know where their parcel is.
             */
            subject: "Your order {$this->order->order_number}",
            replyTo: $this->replyToAddress(),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.orders.confirmation',
            text: 'mail.text.orders.confirmation',
            with: [
                'order' => $this->order,

                /*
                 * The most important setting in the panel. A confirmation
                 * that does not say how to pay produces a customer who thinks
                 * they have paid and a shop waiting for money, and neither
                 * finds out for days.
                 */
                'paymentInstructions' => (string) Setting::value('payment_instructions', ''),
            ],
        );
    }
}
