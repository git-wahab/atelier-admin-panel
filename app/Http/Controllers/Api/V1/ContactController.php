<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\NotifyStaff;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ContactRequest;
use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use App\Support\ClientFingerprint;
use App\Support\Honeypot;
use Illuminate\Http\JsonResponse;

class ContactController extends Controller
{
    /**
     * Answers `{ "ok": true }`, which is the shape the storefront's form
     * already checks with `if (!res.ok)`.
     */
    public function __invoke(ContactRequest $request, NotifyStaff $notifyStaff): JsonResponse
    {
        /*
         * A tripped honeypot is accepted and discarded rather than refused.
         * A refusal tells the sender which field gave them away, and the next
         * attempt leaves it empty.
         */
        if (! Honeypot::wasTripped($request)) {
            $message = ContactMessage::query()->create([
                'name' => $request->string('name')->toString(),
                'email' => $request->string('email')->toString(),
                'topic' => $request->string('topic')->toString(),
                'order_reference' => $request->input('order'),
                'message' => $request->string('message')->toString(),
                'ip_hash' => ClientFingerprint::hash($request),
            ]);

            /*
             * Nothing is sent for a tripped honeypot, which is the point of
             * the guard: spam that reaches the inbox anyway has only changed
             * which inbox it fills.
             */
            $notifyStaff->handle(new ContactMessageReceived($message));
        }

        return new JsonResponse(['ok' => true], 201);
    }
}
