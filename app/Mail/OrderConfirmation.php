<?php

namespace App\Mail;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\URL;

class OrderConfirmation extends ShopMail
{
    public function __construct(public readonly Order $order) {}

    public function envelope(): Envelope
    {
        $subject = $this->order->status === OrderStatus::AwaitingConfirmation
            ? 'Confirm your order'
            : 'Your order';

        return new Envelope(
            subject: "{$subject} {$this->order->order_number}",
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
                'confirmationUrl' => $this->order->status === OrderStatus::AwaitingConfirmation
                    ? URL::temporarySignedRoute('orders.confirm', now()->addWeek(), ['order' => $this->order->order_number])
                    : null,
            ],
        );
    }
}
