<?php

use App\Exceptions\CartConflict;
use App\Http\Middleware\ApiSecurityHeaders;
use App\Http\Middleware\SetPublicCacheHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',

        /*
         * The version is fixed in the path rather than negotiated in a header.
         * A deployed storefront build is still fetching the old shape at the
         * moment you deploy the new one, so a breaking change means a v2 file
         * served alongside this one.
         */
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // An already-signed-in staff member asking for /login belongs on the
        // panel, not on the site root — which would only redirect again.
        $middleware->redirectUsersTo('/admin');

        $middleware->alias([
            'cache.public' => SetPublicCacheHeaders::class,
        ]);

        // Every API response, including the ones an exception renders.
        $middleware->api(append: [
            ApiSecurityHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        /*
         * A cart that no longer matches the shelf is a conflict, not a
         * validation failure: nothing the customer typed is wrong, and the
         * same request would have succeeded a minute earlier.
         */
        $exceptions->render(fn (CartConflict $e, Request $request) => $e->toResponse($request));
    })->create();
