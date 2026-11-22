<?php

namespace App\Mail;

use App\Models\Order;
use App\Support\Money;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Somebody has bought something. Short on purpose: it exists to get a person
 * to the order screen, which holds everything this could repeat.
 */
class NewOrderForStaff extends ShopMail
{
    public function __construct(public readonly Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "New order {$this->order->order_number} — ".Money::format($this->order->total_minor),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.orders.staff-notification',
            text: 'mail.text.orders.staff-notification',
            with: ['order' => $this->order],
        );
    }
}
