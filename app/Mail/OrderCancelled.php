<?php

namespace App\Mail;

use App\Enums\CancellationReason;
use App\Models\Order;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class OrderCancelled extends ShopMail
{
    public function __construct(
        public readonly Order $order,
        public readonly ?CancellationReason $reason = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "{$this->order->order_number} has been cancelled",
            replyTo: $this->replyToAddress(),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.orders.cancelled',
            text: 'mail.text.orders.cancelled',
            with: [
                'order' => $this->order,

                /*
                 * The customer-facing wording, not the reason staff recorded.
                 * Two of the five must not go out in the shop's own words.
                 */
                'explanation' => $this->reason?->customerExplanation(),
            ],
        );
    }
}
