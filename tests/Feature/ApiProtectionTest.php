<?php

use App\Models\Faq;
use App\Models\Order;
use App\Models\Product;
use App\Support\ClientFingerprint;
use Illuminate\Http\Request;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/**
 * What stands in for a login.
 *
 * The public API carries no key — the storefront is a browser application, so
 * any key it sent would be in the bundle and the network tab — which leaves
 * the limits, the origin allowlist and the headers below doing that work.
 */
it('stops a flood of contact messages from one address', function () {
    $body = [
        'name' => 'Ada',
        'email' => 'ada@example.com',
        'topic' => 'Sizing',
        'message' => 'Which size should I pick?',
    ];

    postJson('/api/v1/contact', $body)->assertCreated();
    postJson('/api/v1/contact', $body)->assertCreated();
    postJson('/api/v1/contact', $body)->assertCreated();

    $blocked = postJson('/api/v1/contact', $body)->assertStatus(429);

    /*
     * A customer who has just filled in a form deserves to be told how long
     * to wait, rather than "something went wrong".
     */
    expect($blocked->headers->get('Retry-After'))->not->toBeNull();
});

it('limits order lookups on the submitted number as well as the address', function () {
    Order::factory()->create(['order_number' => 'AT-7F3K2Q', 'email' => 'ada@example.com']);

    /*
     * Each request comes from a different address, so the per-address limit
     * never fires. Without the second key a botnet spread across many
     * addresses could brute-force the email for one known order number while
     * every individual address stayed under its own limit.
     */
    for ($attempt = 1; $attempt <= 10; $attempt++) {
        $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$attempt}"])
            ->postJson('/api/v1/orders/lookup', [
                'orderNumber' => 'AT-7F3K2Q',
                'email' => "guess{$attempt}@example.com",
            ])->assertNotFound();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.200'])
        ->postJson('/api/v1/orders/lookup', [
            'orderNumber' => 'AT-7F3K2Q',
            'email' => 'guess@example.com',
        ])->assertStatus(429);
});

it('counts two different order numbers separately', function () {
    Order::factory()->create(['order_number' => 'AT-AAAAAA', 'email' => 'ada@example.com']);
    Order::factory()->create(['order_number' => 'AT-BBBBBB', 'email' => 'ada@example.com']);

    for ($attempt = 1; $attempt <= 10; $attempt++) {
        $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$attempt}"])
            ->postJson('/api/v1/orders/lookup', ['orderNumber' => 'AT-AAAAAA', 'email' => 'no@example.com'])
            ->assertNotFound();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])
        ->postJson('/api/v1/orders/lookup', ['orderNumber' => 'AT-BBBBBB', 'email' => 'ada@example.com'])
        ->assertOk();
});

it('keys the limiter on a hash rather than on the address itself', function () {
    $request = Request::create('/api/v1/products');
    $request->server->set('REMOTE_ADDR', '203.0.113.7');

    expect(ClientFingerprint::limiterKey($request))->not->toContain('203.0.113.7')
        ->and(ClientFingerprint::hash($request))->toHaveLength(64);
});

it('marks the catalogue cacheable for the window the spec sets', function () {
    Product::factory()->create(['slug' => 'crane']);
    Faq::factory()->create();

    expect(getJson('/api/v1/products')->headers->get('Cache-Control'))->toContain('max-age=300');
    expect(getJson('/api/v1/products/crane')->headers->get('Cache-Control'))->toContain('max-age=300');
    expect(getJson('/api/v1/faqs')->headers->get('Cache-Control'))->toContain('max-age=900');
    expect(getJson('/api/v1/settings')->headers->get('Cache-Control'))->toContain('max-age=900');
});

it('does not cache a failure', function () {
    /*
     * Caching a 404 for five minutes means a product published a moment ago
     * stays missing for five more.
     */
    expect(getJson('/api/v1/products/no-such-thing')->headers->get('Cache-Control'))
        ->not->toContain('max-age=300');
});

it('sends the security headers on every response, failures included', function () {
    Product::factory()->create(['slug' => 'crane']);

    foreach ([getJson('/api/v1/products/crane'), getJson('/api/v1/products/missing')] as $response) {
        expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
            ->and($response->headers->get('X-Frame-Options'))->toBe('DENY')
            ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer');
    }
});

it('allows no origin by default and never a wildcard', function () {
    /*
     * The allowlist is empty until an environment names the storefront, so a
     * misconfigured deployment refuses everybody rather than admitting
     * everybody.
     */
    expect(config('cors.allowed_origins'))->not->toContain('*')
        ->and(config('cors.allowed_origins_patterns'))->toBe([])
        ->and(config('cors.supports_credentials'))->toBeFalse()
        ->and(config('cors.paths'))->toBe(['api/*']);
});

it('exposes no admin capability on the public surface', function () {
    $public = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/'))
        ->map(fn ($route) => $route->getActionName());

    expect($public)->not->toBeEmpty();

    /*
     * The panel is server-rendered Blade over session auth, and there is no
     * admin JSON API. A controller from the admin namespace appearing under
     * /api would make one by accident.
     */
    expect($public->filter(fn (string $action) => str_contains($action, 'Controllers\Admin'))->all())
        ->toBe([]);
});

it('answers a browsers preflight without running the endpoint', function () {
    $response = $this->call('OPTIONS', '/api/v1/orders', server: [
        'HTTP_ORIGIN' => 'https://shop.example.com',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
    ]);

    expect($response->getStatusCode())->toBeLessThan(500)
        ->and(Order::query()->count())->toBe(0);
});
