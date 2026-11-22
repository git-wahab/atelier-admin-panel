<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * A field rendered hidden and expected to stay empty.
 *
 * The cheapest of the three layers the spec stages, and the only one that can
 * be added without the storefront changing: a form that does not render the
 * field sends nothing, and nothing is empty, so an unmodified form keeps
 * working while a form that adds it gains the protection.
 *
 * The minimum-completion-time layer is deliberately not here. It needs a
 * signed timestamp issued with the form, which means the storefront has to
 * fetch and send one — and the contact endpoint's whole promise is that the
 * existing form needs only a changed URL.
 */
class Honeypot
{
    /**
     * Named for something a form-filling bot wants to fill in. A field called
     * `honeypot` is one a bot can learn to leave alone.
     */
    public const FIELD = 'website';

    public static function wasTripped(Request $request): bool
    {
        return trim((string) $request->input(self::FIELD, '')) !== '';
    }
}
