<?php

use App\Enums\DiscountType;
use App\Models\DiscountCode;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Setting;

use function Pest\Laravel\postJson;

/**
 * The endpoint that tells a saved cart what it is still worth.
 *
 * The question running through all of it: a cart in `localStorage` holds only
 * a slug, a size and a quantity, so everything else — whether the product is
 * still sold, what it costs now, how many can be had — has to come back from
 * here, in one request, without becoming an inventory feed.
 */
function bloom(int $stock = 10, int $price = 12000): Product
{
    $product = Product::factory()->create([
        'slug' => 'midnight-bloom',
        'name' => 'Midnight Bloom',
        'price_minor' => $price,
    ]);

    ProductVariant::factory()->for($product)->size('M')->create(['stock' => $stock]);
    ProductVariant::factory()->for($product)->size('L', 1)->create(['stock' => $stock]);

    return $product;
}

function reconcile(array $items, ?string $code = null): array
{
    return postJson('/api/v1/cart/reconcile', array_filter([
        'items' => $items,
        'discountCode' => $code,
    ], fn ($value) => $value !== null))->assertOk()->json('data');
}

function line(string $size = 'M', int $qty = 1, string $slug = 'midnight-bloom'): array
{
    return ['slug' => $slug, 'size' => $size, 'qty' => $qty];
}

it('answers in the documented shape', function () {
    bloom();

    $data = reconcile([line()]);

    expect($data)->toHaveKeys(['lines', 'payable', 'discount', 'totals'])
        ->and($data['totals'])->toHaveKeys([
            'subtotal', 'discount', 'shipping', 'tax', 'total', 'currency',
        ]);

    expect($data['lines'][0])->toHaveKeys([
        'slug', 'size', 'qty', 'buyableQty', 'status', 'available',
        'name', 'image', 'sizes', 'unitPrice', 'lineTotal',
    ]);
});

it('resolves a line that is still on sale', function () {
    bloom();

    $data = reconcile([line('M', 2)]);

    expect($data['lines'][0])->toMatchArray([
        'slug' => 'midnight-bloom',
        'size' => 'M',
        'qty' => 2,
        'buyableQty' => 2,
        'status' => 'ok',
        'available' => null,
        'name' => 'Midnight Bloom',
        'unitPrice' => 12000,
        'lineTotal' => 24000,
    ]);

    expect($data['payable'])->toBeTrue();
});

it('carries what a cart row renders, so the storefront needs no second request', function () {
    $product = bloom();
    ProductImage::factory()->for($product)->hoodie()->create([
        'alt' => 'Midnight Bloom hoodie',
        'width' => 900,
        'height' => 1200,
    ]);

    $data = reconcile([line()]);

    expect($data['lines'][0]['name'])->toBe('Midnight Bloom')
        ->and($data['lines'][0]['image'])->toMatchArray([
            'alt' => 'Midnight Bloom hoodie',
            'width' => 900,
            'height' => 1200,
        ])
        ->and($data['lines'][0]['image']['src'])->toContain('http');
});

it('offers the product\'s other sizes, so a dead line can be swapped', function () {
    bloom();

    $data = reconcile([line('M')]);

    expect($data['lines'][0]['sizes'])->toBe(['M', 'L']);
});

it('caps the quantity at what is on the shelf and says how many that is', function () {
    bloom(stock: 3);

    $data = reconcile([line('M', 10)]);

    expect($data['lines'][0])->toMatchArray([
        'qty' => 10,
        'buyableQty' => 3,
        'status' => 'insufficient_stock',
        'available' => 3,
        'lineTotal' => 36000,
    ]);

    expect($data['payable'])->toBeFalse();
});

it('reports a size with nothing left as short rather than withdrawn', function () {
    bloom(stock: 0);

    $data = reconcile([line('M')]);

    expect($data['lines'][0])->toMatchArray([
        'buyableQty' => 0,
        'status' => 'insufficient_stock',
        'available' => 0,
        'lineTotal' => 0,
    ]);

    /* The size still exists, so it can come back; `gone` would tell the
     * visitor to stop waiting for it. */
    expect($data['lines'][0]['sizes'])->toContain('M');
});

it('sends no stock figure for a line that can be bought in full', function () {
    bloom(stock: 40);

    $data = reconcile([line('M', 2)]);

    /* The whole point of the rule: 40 in stock is the shop's business, and a
     * line nobody is short of reveals nothing. */
    expect($data['lines'][0]['available'])->toBeNull();
});

it('never reports a negative count, however the row got that way', function () {
    bloom();

    /* Neither the variant form (`min:0`) nor `adjustStock` (`max(0, …)`) can
     * write this, so it is forced past both — the point is that a shopper
     * never reads "only -3 left" even if a row is somehow corrupt. */
    ProductVariant::query()->firstWhere('size', 'M')->forceFill(['stock' => -3])->saveQuietly();

    $data = reconcile([line('M', 2)]);

    expect($data['lines'][0])->toMatchArray([
        'status' => 'insufficient_stock',
        'available' => 0,
        'buyableQty' => 0,
        'lineTotal' => 0,
    ]);
});

it('marks a discontinued size unavailable and keeps the product', function () {
    $product = bloom();
    ProductVariant::factory()->for($product)->size('XS')->inactive()->create();

    $data = reconcile([line('XS')]);

    expect($data['lines'][0])->toMatchArray([
        'status' => 'unavailable',
        'buyableQty' => 0,
        'unitPrice' => null,
        'lineTotal' => 0,
        'name' => 'Midnight Bloom',
    ]);

    /* Still swappable: the remedy for this line differs from the remedy for a
     * withdrawn product, which is why the two statuses are not one. */
    expect($data['lines'][0]['sizes'])->toBe(['M', 'L']);
});

it('marks a withdrawn product gone, with nothing to offer in its place', function () {
    Product::factory()->unpublished()->create(['slug' => 'midnight-bloom'])
        ->variants()->create(['size' => 'M', 'stock' => 5, 'is_active' => true, 'position' => 0]);

    $data = reconcile([line()]);

    expect($data['lines'][0])->toMatchArray([
        'status' => 'gone',
        'buyableQty' => 0,
        'name' => null,
        'image' => null,
        'unitPrice' => null,
        'lineTotal' => 0,
        'sizes' => [],
    ]);
});

it('treats a slug that never existed as gone rather than a validation failure', function () {
    bloom();

    $data = reconcile([line(slug: 'no-such-hoodie')]);

    expect($data['lines'][0]['status'])->toBe('gone')
        ->and($data['payable'])->toBeFalse();
});

it('answers 200 for a cart in which nothing survives', function () {
    $data = reconcile([line(slug: 'gone-one'), line(slug: 'gone-two')]);

    expect($data['payable'])->toBeFalse()
        ->and($data['totals']['subtotal'])->toBe(0)
        ->and($data['totals']['total'])->toBe(0);
});

it('charges no postage on a cart worth nothing', function () {
    Setting::put('shipping_flat_minor', 500);

    $data = reconcile([line(slug: 'gone-one')]);

    expect($data['totals']['shipping'])->toBe(0)
        ->and($data['totals']['total'])->toBe(0);
});

it('totals the cart over what can be bought, not what was asked for', function () {
    bloom(stock: 2);
    Setting::put('shipping_flat_minor', 500);
    Setting::put('tax_rate_bp', 850);

    $data = reconcile([line('M', 10)]);

    /* Two at 12000, not ten: a total computed from the asked-for ten is a
     * figure the customer is never charged. */
    expect($data['totals'])->toMatchArray([
        'subtotal' => 24000,
        'discount' => 0,
        'shipping' => 500,
        'tax' => 2040,
        'total' => 26540,
    ]);
});

it('reaches the same totals as the order it precedes', function () {
    bloom();
    Setting::put('shipping_flat_minor', 500);
    Setting::put('tax_rate_bp', 850);

    DiscountCode::factory()->create([
        'code' => 'WELCOME10',
        'type' => DiscountType::Percent,
        'value' => 10,
        'is_active' => true,
    ]);

    $preview = reconcile([line('M', 2)], 'WELCOME10')['totals'];

    $order = postJson('/api/v1/orders', [
        'items' => [line('M', 2)],
        'email' => 'ada@example.com',
        'firstName' => 'Ada',
        'lastName' => 'Lovelace',
        'address1' => '1 Analytical Way',
        'city' => 'London',
        'postcode' => 'W1 1AA',
        'country' => 'United Kingdom',
        'discountCode' => 'WELCOME10',
    ])->assertCreated()->json('data');

    /* The promise the cart page makes. If these two ever disagree, the
     * customer was shown one figure and charged another. */
    foreach (['subtotal', 'discount', 'shipping', 'tax', 'total'] as $figure) {
        expect($preview[$figure])->toBe($order[$figure], "the {$figure} differs");
    }
});

it('applies a discount against the reconciled subtotal, not the asked-for one', function () {
    bloom(stock: 2);

    DiscountCode::factory()->create([
        'code' => 'BIGSPEND',
        'type' => DiscountType::Percent,
        'value' => 10,
        'min_subtotal_minor' => 100000,
        'is_active' => true,
    ]);

    /* Ten would clear the minimum; two is what the shelf holds, and two is
     * what the code is judged against. */
    $data = reconcile([line('M', 10)], 'BIGSPEND');

    expect($data['discount'])->toMatchArray(['valid' => false, 'reason' => 'below_minimum'])
        ->and($data['totals']['discount'])->toBe(0);
});

it('reports a good code in the shape the validate endpoint uses', function () {
    bloom();

    DiscountCode::factory()->create([
        'code' => 'WELCOME10',
        'type' => DiscountType::Percent,
        'value' => 10,
        'is_active' => true,
    ]);

    $data = reconcile([line('M', 2)], 'welcome10');

    expect($data['discount'])->toMatchArray([
        'valid' => true,
        'code' => 'WELCOME10',
        'type' => 'percent',
        'discount' => 2400,
    ]);

    expect($data['totals']['discount'])->toBe(2400);
});

it('reports an unknown code without failing the request', function () {
    bloom();

    $data = reconcile([line()], 'NOPE');

    expect($data['discount'])->toMatchArray(['valid' => false, 'reason' => 'not_found'])
        ->and($data['payable'])->toBeTrue();
});

it('sends no discount block when no code was sent', function () {
    bloom();

    expect(reconcile([line()])['discount'])->toBeNull();
});

it('redeems nothing, because it only previews', function () {
    bloom();

    $code = DiscountCode::factory()->create([
        'code' => 'WELCOME10',
        'type' => DiscountType::Percent,
        'value' => 10,
        'times_redeemed' => 4,
        'is_active' => true,
    ]);

    reconcile([line('M', 2)], 'WELCOME10');

    expect($code->fresh()->times_redeemed)->toBe(4);
});

it('moves no stock, because it only previews', function () {
    bloom(stock: 7);

    reconcile([line('M', 3)]);

    expect(ProductVariant::query()->firstWhere('size', 'M')->stock)->toBe(7);
});

it('sums duplicate lines before reconciling them, as checkout does', function () {
    bloom(stock: 10);

    $data = reconcile([line('M', 2), line('M', 3)]);

    expect($data['lines'])->toHaveCount(1)
        ->and($data['lines'][0]['qty'])->toBe(5)
        ->and($data['lines'][0]['lineTotal'])->toBe(60000);
});

it('catches a per-line cap dodged by repeating the line', function () {
    bloom(stock: 100);

    /* Ten lines of ten is one line of a hundred, and the cap rejects it as
     * one — the same closure `StoreOrderRequest` makes. */
    $items = array_fill(0, 10, line('M', 10));

    postJson('/api/v1/cart/reconcile', ['items' => $items])
        ->assertStatus(422)
        ->assertJsonValidationErrors('items.0.qty');
});

it('keeps the lines in the order they were sent', function () {
    bloom();
    $crane = Product::factory()->create(['slug' => 'whispering-crane-bird']);
    ProductVariant::factory()->for($crane)->size('S')->create(['stock' => 4]);

    $data = reconcile([
        line('L'),
        line('S', 1, 'whispering-crane-bird'),
        line('M'),
    ]);

    expect(array_column($data['lines'], 'size'))->toBe(['L', 'S', 'M']);
});

it('costs the same whether the cart holds one line or four', function () {
    $product = bloom(stock: 10);
    ProductVariant::factory()->for($product)->size('S', 2)->create(['stock' => 10]);
    ProductVariant::factory()->for($product)->size('XL', 3)->create(['stock' => 10]);

    $queriesFor = function (array $items): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        reconcile($items);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $one = $queriesFor([line('M')]);
    $four = $queriesFor([line('M'), line('L'), line('S'), line('XL')]);

    /*
     * The invariant, not a threshold: the endpoint exists because the
     * alternative was a request per slug, and it would be no better if it
     * quietly became a query per line. One product either way, so any
     * difference here is per-line work.
     */
    expect($four)->toBe($one);
});

it('rejects a cart that is empty or too large', function (array $items, string $field) {
    postJson('/api/v1/cart/reconcile', ['items' => $items])
        ->assertStatus(422)
        ->assertJsonValidationErrors($field);
})->with([
    'no lines' => [[], 'items'],

    /* Distinct slugs on purpose: twenty-one copies of one line are merged
     * into a single line of twenty-one by `CartLines` before this rule is
     * reached, and would fail the per-line quantity cap instead. */
    'too many lines' => [
        array_map(
            fn (int $n) => ['slug' => "hoodie-{$n}", 'size' => 'M', 'qty' => 1],
            range(1, 21),
        ),
        'items',
    ],
    'no quantity' => [[['slug' => 'a', 'size' => 'M']], 'items.0.qty'],
    'zero quantity' => [[['slug' => 'a', 'size' => 'M', 'qty' => 0]], 'items.0.qty'],
    'no size' => [[['slug' => 'a', 'qty' => 1]], 'items.0.size'],
]);

it('is limited to 30 calls a minute', function () {
    bloom();

    foreach (range(1, 30) as $ignored) {
        postJson('/api/v1/cart/reconcile', ['items' => [line()]])->assertOk();
    }

    postJson('/api/v1/cart/reconcile', ['items' => [line()]])->assertStatus(429);
});

it('caches nothing, because no two carts share an answer', function () {
    bloom();

    $response = postJson('/api/v1/cart/reconcile', ['items' => [line()]])->assertOk();

    expect($response->headers->get('Cache-Control'))->not->toContain('public');
});
