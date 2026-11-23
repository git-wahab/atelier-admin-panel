<?php

use App\Http\Controllers\Api\V1\CartReconcileController;
use App\Http\Controllers\Api\V1\CollectionController;
use App\Http\Controllers\Api\V1\ContactController;
use App\Http\Controllers\Api\V1\DiscountValidationController;
use App\Http\Controllers\Api\V1\FaqController;
use App\Http\Controllers\Api\V1\NewsletterController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\OrderLookupController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\SettingController;
use Illuminate\Support\Facades\Route;

/*
 * The storefront's only way in. Every route here is anonymous: the storefront
 * is a browser application, so any key it carried would be in the bundle and
 * the network tab. Rate limiting, an origin allowlist and server-side
 * recomputation of every amount do the work a login would otherwise do.
 *
 * The `v1` is fixed in the path by `apiPrefix` in bootstrap/app.php. A
 * breaking change to a response shape means a `v2` alongside this file, never
 * an edit in place: a deployed storefront build is still fetching the old
 * shape at the moment you deploy the new one.
 */

/*
 * Reads. Cached at the edge for the window the spec sets per endpoint, which
 * is why a sold-out size can still render as available for a few minutes —
 * the picker is advisory, and the order transaction is what is authoritative.
 */
Route::middleware('throttle:public-read')->group(function () {
    Route::middleware('cache.public:5')->group(function () {
        Route::get('products', [ProductController::class, 'index'])->name('api.products.index');
        Route::get('products/{slug}', [ProductController::class, 'show'])->name('api.products.show');
        Route::get('collections', [CollectionController::class, 'index'])->name('api.collections.index');
        Route::get('collections/{slug}', [CollectionController::class, 'show'])->name('api.collections.show');
    });

    Route::middleware('cache.public:15')->group(function () {
        Route::get('faqs', FaqController::class)->name('api.faqs');
        Route::get('settings', SettingController::class)->name('api.settings');
    });
});

/*
 * A read that cannot be cached, which is why it sits between the two groups
 * rather than in either.
 *
 * It answers a question about one visitor's cart, so no two requests share an
 * answer and an edge cache would hold a hit rate of zero. It changes nothing
 * either, so it is not a write — but it does real work per call, which is why
 * it has a limiter of its own rather than drawing on the catalogue's pool.
 */
Route::post('cart/reconcile', CartReconcileController::class)
    ->middleware('throttle:cart-reconcile')
    ->name('api.cart.reconcile');

/*
 * Writes. Each carries its own limiter because the cost of abuse differs: a
 * flood of lookups is an attempt to walk the order book, a flood of contact
 * messages is spam, and a flood of orders is staff attention wasted.
 */
Route::post('orders', [OrderController::class, 'store'])
    ->middleware('throttle:orders')
    ->name('api.orders.store');

Route::post('orders/lookup', OrderLookupController::class)
    ->middleware('throttle:order-lookup')
    ->name('api.orders.lookup');

Route::post('discounts/validate', DiscountValidationController::class)
    ->middleware('throttle:discount-validate')
    ->name('api.discounts.validate');

Route::post('contact', ContactController::class)
    ->middleware('throttle:contact')
    ->name('api.contact');

Route::post('newsletter', NewsletterController::class)
    ->middleware('throttle:newsletter')
    ->name('api.newsletter');
