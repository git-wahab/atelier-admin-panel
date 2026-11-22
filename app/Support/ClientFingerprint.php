<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * An address, as something that can be counted without being stored.
 *
 * The rate limiter's store and three customer-facing tables all need to tell
 * one caller from another. None of them needs to know who that caller is, and
 * a raw address in a limiter key is personal data sitting in the cache with
 * no retention policy and no reason to be there.
 */
class ClientFingerprint
{
    /**
     * Keyed with the application key, so the same address hashes differently
     * in two installations and a stolen table cannot be matched against a
     * rainbow table of every IPv4 address — all four billion of which fit
     * comfortably on a laptop.
     */
    public static function hash(Request $request): string
    {
        return hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));
    }

    /**
     * Shortened for a limiter key, where the full digest is wasted bytes in
     * every cache write. Eight bytes of a keyed hash is far more entropy than
     * the address space it stands for.
     */
    public static function limiterKey(Request $request): string
    {
        return substr(self::hash($request), 0, 16);
    }
}
