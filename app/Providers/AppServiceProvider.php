<?php

namespace App\Providers;

use App\Support\ClientFingerprint;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->rateLimitThePublicApi();
    }

    /**
     * The public API carries no key, so these limits are most of what bounds
     * the damage any single source can do.
     *
     * Every limiter is keyed on a hash of the address rather than the address
     * itself: the limiter store would otherwise hold personal data with no
     * retention policy and no reason to.
     *
     * Where two limits are given, both apply. A per-minute limit alone stops a
     * burst and permits a patient attacker to keep going all day at just under
     * the threshold.
     */
    private function rateLimitThePublicApi(): void
    {
        RateLimiter::for('public-read', fn (Request $request) => Limit::perMinute(120)
            ->by('read:'.ClientFingerprint::limiterKey($request)));

        RateLimiter::for('orders', fn (Request $request) => [
            Limit::perMinute(5)->by('order-min:'.ClientFingerprint::limiterKey($request)),
            Limit::perHour(20)->by('order-hr:'.ClientFingerprint::limiterKey($request)),
        ]);

        /*
         * Limited on the submitted order number as well as the address, and
         * that second key is the one that matters. Without it a botnet spread
         * across many addresses could brute-force the email for one known
         * order number while every individual address stayed under its own
         * limit.
         */
        RateLimiter::for('order-lookup', fn (Request $request) => [
            Limit::perMinute(10)->by('lookup-min:'.ClientFingerprint::limiterKey($request)),
            Limit::perHour(30)->by('lookup-hr:'.ClientFingerprint::limiterKey($request)),
            Limit::perMinute(10)->by('lookup-num:'.strtoupper(trim((string) $request->input('orderNumber')))),
        ]);

        RateLimiter::for('contact', fn (Request $request) => [
            Limit::perMinute(3)->by('contact-min:'.ClientFingerprint::limiterKey($request)),
            Limit::perHour(10)->by('contact-hr:'.ClientFingerprint::limiterKey($request)),
        ]);

        RateLimiter::for('newsletter', fn (Request $request) => [
            Limit::perMinute(3)->by('news-min:'.ClientFingerprint::limiterKey($request)),
            Limit::perHour(10)->by('news-hr:'.ClientFingerprint::limiterKey($request)),
        ]);

        RateLimiter::for('discount-validate', fn (Request $request) => Limit::perMinute(20)
            ->by('discount:'.ClientFingerprint::limiterKey($request)));

        /*
         * Looser than the writes and tighter than the catalogue's pool. The
         * cart page calls this on mount and again whenever a line changes, so
         * a real shopping session makes a dozen or so calls — but each one is
         * uncacheable and does its own queries, so it cannot draw on the 120 a
         * minute that a CDN mostly absorbs on the shop's behalf.
         */
        RateLimiter::for('cart-reconcile', fn (Request $request) => Limit::perMinute(30)
            ->by('cart:'.ClientFingerprint::limiterKey($request)));
    }
}
