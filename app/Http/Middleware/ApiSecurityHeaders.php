<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The headers every API response carries.
 *
 * There is no account system to compromise here, so the perimeter is the admin
 * session and this API — and what this API returns is customer addresses.
 */
class ApiSecurityHeaders
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        /*
         * JSON that a browser is talked into reading as HTML is the whole
         * sniffing attack, and these responses contain attacker-supplied
         * strings: a customer note, a contact message, a product name.
         */
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');

        /*
         * An order number is half of a lookup credential, and it travels in
         * the path of nothing here — but a future endpoint that puts one in a
         * URL should not leak it to whatever the visitor clicks next.
         */
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
