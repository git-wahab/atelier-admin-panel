<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class OrderConfirmed extends ShopMail
{
    public function __construct(public readonly Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Order {$this->order->order_number} confirmed",
            replyTo: $this->replyToAddress(),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.orders.confirmed',
            text: 'mail.text.orders.confirmed',
            with: ['order' => $this->order],
        );
    }
}
