<?php

namespace App\Mail;

use App\Models\ContactMessage;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Somebody used the contact form.
 *
 * The property is `$contactMessage`, not `$message`, and the view receives it
 * as `$contact`. Laravel injects its own `Illuminate\Mail\Message` into every
 * mail view under `$message`, so a mailable with a property of that name has
 * it silently shadowed: the view reads the framework's object, every field
 * comes back undefined, and the render throws on the first protected one.
 */
class ContactMessageReceived extends ShopMail
{
    public function __construct(public readonly ContactMessage $contactMessage) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Contact form: {$this->contactMessage->topic}",

            /*
             * Replying goes straight to whoever wrote in, so a staff member
             * can answer from their own mail client without copying an
             * address out of the panel.
             */
            replyTo: [new Address($this->contactMessage->email, $this->contactMessage->name)],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.contact.received',
            text: 'mail.text.contact.received',
            with: ['contact' => $this->contactMessage],
        );
    }
}
