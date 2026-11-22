<?php

namespace App\Mail;

use App\Models\Order;
use App\Models\Setting;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

class OrderShipped extends ShopMail
{
    public function __construct(public readonly Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "{$this->order->order_number} is on its way",
            replyTo: $this->replyToAddress(),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.orders.shipped',
            text: 'mail.text.orders.shipped',
            with: [
                'order' => $this->order,
                'trackingUrl' => $this->trackingUrl(),
            ],
        );
    }

    /**
     * Built from a template the shop sets, not from a list of carriers held
     * here.
     *
     * A built-in carrier list is a thing that rots: the URLs change, the shop
     * switches courier, and the mail quietly links somewhere wrong. An empty
     * template means the mail prints the carrier and number without a link,
     * which is still everything the customer needs to look it up themselves.
     */
    private function trackingUrl(): ?string
    {
        $template = trim((string) Setting::value('tracking_url_template', ''));

        if ($template === '' || $this->order->tracking_number === null) {
            return null;
        }

        return Str::replace('{number}', rawurlencode($this->order->tracking_number), $template);
    }
}
