<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Marks a read endpoint cacheable for a number of minutes.
 *
 * Written as middleware rather than set in each controller because the window
 * belongs beside the route that serves it: reading `routes/api.php` then shows
 * what the storefront and any CDN in front of it will hold, without opening
 * nine controllers to find out.
 */
class SetPublicCacheHeaders
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $minutes = '5'): Response
    {
        $response = $next($request);

        /*
         * A failure is not cached. Caching a 404 for five minutes means a
         * product published a moment ago stays missing for five more, and
         * caching a 500 spreads one bad render across every visitor.
         */
        if ($response->isSuccessful()) {
            $response->headers->set('Cache-Control', 'public, max-age='.((int) $minutes * 60));
        }

        return $response;
    }
}
