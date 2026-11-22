<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ContactRequest;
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
    public function __invoke(ContactRequest $request): JsonResponse
    {
        /*
         * A tripped honeypot is accepted and discarded rather than refused.
         * A refusal tells the sender which field gave them away, and the next
         * attempt leaves it empty.
         */
        if (! Honeypot::wasTripped($request)) {
            ContactMessage::query()->create([
                'name' => $request->string('name')->toString(),
                'email' => $request->string('email')->toString(),
                'topic' => $request->string('topic')->toString(),
                'order_reference' => $request->input('order'),
                'message' => $request->string('message')->toString(),
                'ip_hash' => ClientFingerprint::hash($request),
            ]);
        }

        return new JsonResponse(['ok' => true], 201);
    }
}
