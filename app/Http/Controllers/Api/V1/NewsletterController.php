<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\NewsletterRequest;
use App\Models\NewsletterSubscriber;
use App\Support\ClientFingerprint;
use App\Support\Honeypot;
use Illuminate\Http\JsonResponse;

class NewsletterController extends Controller
{
    /**
     * Always answers `{ "ok": true }`, including for an address already on the
     * list.
     *
     * Telling a caller whether an address is subscribed makes this endpoint a
     * membership oracle for any address somebody cares to test — and the
     * answer is of no use to the person actually signing up, who gets what
     * they asked for either way.
     */
    public function __invoke(NewsletterRequest $request): JsonResponse
    {
        if (! Honeypot::wasTripped($request)) {
            NewsletterSubscriber::subscribe(
                email: $request->string('email')->toString(),
                source: $request->input('source'),
                ipHash: ClientFingerprint::hash($request),
            );
        }

        return new JsonResponse(['ok' => true], 201);
    }
}
