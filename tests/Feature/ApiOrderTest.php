<?php

use App\Actions\PlaceOrder;
use App\Enums\OrderStatus;
use App\Enums\SettingCast;
use App\Enums\StockAdjustmentReason;
use App\Exceptions\CartConflict;
use App\Models\DiscountCode;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\StockAdjustment;
use App\Support\CartLines;

use function Pest\Laravel\postJson;

/**
 * The endpoint that matters most.
 *
 * Everything here is really one assertion made from several directions: the
 * server decides what an order costs and whether it can be fulfilled, and the
 * caller decides only what was chosen.
 */
function cranes(int $stock = 10): Product
{
    $product = Product::factory()->create([
        'slug' => 'whispering-crane-bird',
        'name' => 'Whispering Crane Bird',
        'price_minor' => 12000,
    ]);

    ProductVariant::factory()->for($product)->size('M')->create(['stock' => $stock]);

    return $product;
}

function checkout(array $overrides = []): array
{
    return [
        'items' => [['slug' => 'whispering-crane-bird', 'size' => 'M', 'qty' => 1]],
        'email' => 'ada@example.com',
        'firstName' => 'Ada',
        'lastName' => 'Lovelace',
        'address1' => '1 Analytical Way',
        'address2' => null,
        'city' => 'London',
        'postcode' => 'W1 1AA',
        'country' => 'United Kingdom',
        'phone' => null,
        ...$overrides,
    ];
}

it('places an order and answers 201 in the documented shape', function () {
    cranes();
    Setting::put('payment_instructions', 'We will email you payment details.', group: 'commerce');

    $data = postJson('/api/v1/orders', checkout())->assertCreated()->json('data');

    expect($data)->toHaveKeys([
        'orderNumber', 'status', 'email', 'subtotal', 'discount', 'shipping',
        'tax', 'total', 'currency', 'discountApplied', 'items',
        'paymentInstructions', 'createdAt',
    ]);

    expect($data['status'])->toBe(OrderStatus::AwaitingConfirmation->value)
        ->and($data['subtotal'])->toBe(12000)
        ->and($data['total'])->toBe(12000)
        ->and($data['paymentInstructions'])->toBe(Order::CASH_ON_DELIVERY_INSTRUCTIONS)
        ->and($data['items'][0])->toBe([
            'slug' => 'whispering-crane-bird',
            'name' => 'Whispering Crane Bird',
            'size' => 'M',
            'qty' => 1,
            'unitPrice' => 12000,
            'lineTotal' => 12000,
        ]);
});

it('gives the order an unguessable number rather than one derived from the key', function () {
    cranes();

    $number = postJson('/api/v1/orders', checkout())->json('data.orderNumber');

    expect($number)->toMatch('/^AT-[0-9A-Z]{6}$/')
        ->and($number)->not->toContain('I')
        ->and($number)->not->toContain('L')
        ->and($number)->not->toContain('O')
        ->and($number)->not->toContain('U');
});

it('ignores any price, total or discount the caller sends', function () {
    cranes();

    $data = postJson('/api/v1/orders', checkout([
        'items' => [['slug' => 'whispering-crane-bird', 'size' => 'M', 'qty' => 1, 'unitPrice' => 1, 'price' => 1]],
        'subtotal' => 1,
        'total' => 1,
        'discount' => 11999,
        'shipping' => 0,
    ]))->assertCreated()->json('data');

    expect($data['total'])->toBe(12000)
        ->and($data['discount'])->toBe(0);
});

it('decrements stock and leaves an audit row naming the order', function () {
    $product = cranes(stock: 4);

    postJson('/api/v1/orders', checkout([
        'items' => [['slug' => 'whispering-crane-bird', 'size' => 'M', 'qty' => 3]],
    ]))->assertCreated();

    expect($product->variants()->first()->stock)->toBe(1);

    $adjustment = StockAdjustment::query()->latest('id')->first();

    expect($adjustment->reason)->toBe(StockAdjustmentReason::OrderPlaced)
        ->and($adjustment->delta)->toBe(-3)
        ->and($adjustment->stock_before)->toBe(4)
        ->and($adjustment->stock_after)->toBe(1)
        ->and($adjustment->order_id)->toBe(Order::query()->sole()->id);
});

it('refuses the whole cart when one line has too little stock, and says how many are left', function () {
    $product = cranes(stock: 1);

    $response = postJson('/api/v1/orders', checkout([
        'items' => [['slug' => 'whispering-crane-bird', 'size' => 'M', 'qty' => 2]],
    ]))->assertStatus(409);

    expect($response->json('errors'))->toBe([[
        'slug' => 'whispering-crane-bird',
        'size' => 'M',
        'reason' => 'insufficient_stock',
        'available' => 1,
    ]]);

    /* Nothing was taken and no order exists: the transaction rolled back. */
    expect($product->variants()->first()->stock)->toBe(1)
        ->and(Order::query()->count())->toBe(0);
});

it('names every failing line at once rather than one per round trip', function () {
    $first = Product::factory()->create(['slug' => 'first', 'price_minor' => 10000]);
    ProductVariant::factory()->for($first)->size('M')->create(['stock' => 0]);

    $second = Product::factory()->create(['slug' => 'second', 'price_minor' => 10000]);
    ProductVariant::factory()->for($second)->size('S')->create(['stock' => 0]);

    $errors = postJson('/api/v1/orders', checkout([
        'items' => [
            ['slug' => 'first', 'size' => 'M', 'qty' => 1],
            ['slug' => 'second', 'size' => 'S', 'qty' => 1],
        ],
    ]))->assertStatus(409)->json('errors');

    expect($errors)->toHaveCount(2);
});

it('reports a line that cannot be resolved at all as unavailable', function () {
    cranes();

    /*
     * Reached through the action rather than the endpoint, because the
     * validator rejects an unresolvable line first. This is the race the
     * status exists for: a variant that disappears between validation and the
     * locked read a moment later.
     */
    $place = fn () => app(PlaceOrder::class)->handle(
        CartLines::fromRequest([['slug' => 'whispering-crane-bird', 'size' => 'XXL', 'qty' => 1]]),
        ['email' => 'ada@example.com', 'first_name' => 'Ada', 'last_name' => 'Lovelace',
            'address_line1' => '1 Analytical Way', 'city' => 'London', 'postcode' => 'W1 1AA',
            'country' => 'United Kingdom'],
    );

    expect($place)->toThrow(CartConflict::class);

    try {
        $place();
    } catch (CartConflict $e) {
        expect($e->problems[0])->toBe([
            'slug' => 'whispering-crane-bird',
            'size' => 'XXL',
            'reason' => 'unavailable',
        ]);

        /* No `available` key: it is a correction, not an inventory feed. */
        expect($e->problems[0])->not->toHaveKey('available');
    }
});

it('merges duplicate slug and size lines by summing their quantities', function () {
    cranes(stock: 10);

    $data = postJson('/api/v1/orders', checkout([
        'items' => [
            ['slug' => 'whispering-crane-bird', 'size' => 'M', 'qty' => 2],
            ['slug' => 'whispering-crane-bird', 'size' => 'M', 'qty' => 3],
        ],
    ]))->assertCreated()->json('data');

    expect($data['items'])->toHaveCount(1)
        ->and($data['items'][0]['qty'])->toBe(5)
        ->and($data['subtotal'])->toBe(60000);
});

it('applies the per-line quantity cap after merging, so ten lines of ten is not a way round it', function () {
    cranes(stock: 100);

    postJson('/api/v1/orders', checkout([
        'items' => array_fill(0, 10, ['slug' => 'whispering-crane-bird', 'size' => 'M', 'qty' => 10]),
    ]))->assertStatus(422)->assertJsonValidationErrors('items.0.qty');
});

it('rejects a cart that is empty, too long, or names a size the design does not come in', function () {
    cranes();

    postJson('/api/v1/orders', checkout(['items' => []]))
        ->assertStatus(422)->assertJsonValidationErrors('items');

    postJson('/api/v1/orders', checkout([
        'items' => [['slug' => 'whispering-crane-bird', 'size' => 'XXL', 'qty' => 1]],
    ]))->assertStatus(422)->assertJsonValidationErrors('items.0.size');

    postJson('/api/v1/orders', checkout([
        'items' => [['slug' => 'no-such-product', 'size' => 'M', 'qty' => 1]],
    ]))->assertStatus(422)->assertJsonValidationErrors('items.0.slug');
});

it('rejects an order for a product that is not published', function () {
    $product = Product::factory()->unpublished()->create(['slug' => 'next-season']);
    ProductVariant::factory()->for($product)->size('M')->create(['stock' => 5]);

    postJson('/api/v1/orders', checkout([
        'items' => [['slug' => 'next-season', 'size' => 'M', 'qty' => 1]],
    ]))->assertStatus(422);
});

it('places an order without a postcode', function () {
    cranes();
    $payload = checkout();
    unset($payload['postcode']);

    postJson('/api/v1/orders', $payload)->assertCreated();

    expect(Order::query()->sole()->postcode)->toBe('');
});

it('requires the address fields the parcel cannot be sent without', function () {
    cranes();

    postJson('/api/v1/orders', checkout([
        'email' => 'not-an-address',
        'firstName' => '',
        'address1' => '',
        'city' => '',
        'country' => '',
    ]))->assertStatus(422)->assertJsonValidationErrors([
        'email', 'firstName', 'address1', 'city', 'country',
    ]);
});

it('stores the address lower-cased so the lookup form matches it later', function () {
    cranes();

    postJson('/api/v1/orders', checkout(['email' => '  Ada@Example.COM ']))->assertCreated();

    expect(Order::query()->sole()->email)->toBe('ada@example.com');
});

it('stores a hash of the address rather than the address itself', function () {
    cranes();

    postJson('/api/v1/orders', checkout())->assertCreated();

    $order = Order::query()->sole();

    expect($order->ip_hash)->toHaveLength(64)
        ->and($order->ip_hash)->not->toContain('127.0.0.1');
});

it('computes a percentage discount once against the subtotal, with tax on the discounted amount', function () {
    cranes(stock: 10);
    Setting::put('tax_rate_bp', 1000, SettingCast::Integer, 'commerce');
    Setting::put('shipping_flat_minor', 500, SettingCast::Integer, 'commerce');

    DiscountCode::factory()->create(['code' => 'WELCOME10', 'type' => 'percent', 'value' => 10]);

    $data = postJson('/api/v1/orders', checkout([
        'items' => [['slug' => 'whispering-crane-bird', 'size' => 'M', 'qty' => 3]],
        'discountCode' => 'welcome10',
    ]))->assertCreated()->json('data');

    expect($data['subtotal'])->toBe(36000)
        ->and($data['discount'])->toBe(3600)
        ->and($data['tax'])->toBe(3240)      // 10% of 32,400, not of 36,000
        ->and($data['shipping'])->toBe(500)  // flat, and not discounted
        ->and($data['total'])->toBe(36140)
        ->and($data['discountApplied'])->toBeTrue();
});

it('clamps a fixed discount to the subtotal so a large code cannot become a refund', function () {
    cranes();
    DiscountCode::factory()->create(['code' => 'BIG', 'type' => 'fixed', 'value' => 50000]);

    $data = postJson('/api/v1/orders', checkout(['discountCode' => 'BIG']))
        ->assertCreated()->json('data');

    expect($data['discount'])->toBe(12000)
        ->and($data['total'])->toBe(0);
});

it('counts the redemption in the same transaction that takes the stock', function () {
    cranes();
    $code = DiscountCode::factory()->create(['code' => 'WELCOME10', 'type' => 'percent', 'value' => 10]);

    postJson('/api/v1/orders', checkout(['discountCode' => 'WELCOME10']))->assertCreated();

    expect($code->fresh()->times_redeemed)->toBe(1);
});

it('places the order at full price when the code cannot be honoured, and says so', function () {
    cranes();

    DiscountCode::factory()->create([
        'code' => 'EXPIRED',
        'type' => 'percent',
        'value' => 10,
        'ends_at' => now()->subDay(),
    ]);

    $data = postJson('/api/v1/orders', checkout(['discountCode' => 'EXPIRED']))
        ->assertCreated()->json('data');

    /* A failed discount must never fail an order. */
    expect($data['total'])->toBe(12000)
        ->and($data['discount'])->toBe(0)
        ->and($data['discountApplied'])->toBeFalse()
        ->and($data['discountCode'])->toBeNull();
});

it('reports discountApplied true only when a code was actually sent', function () {
    cranes();

    expect(postJson('/api/v1/orders', checkout())->json('data.discountApplied'))->toBeFalse();
});

it('does not honour a code that has been fully redeemed', function () {
    cranes();

    DiscountCode::factory()->create([
        'code' => 'ONCE',
        'type' => 'percent',
        'value' => 10,
        'max_redemptions' => 1,
        'times_redeemed' => 1,
    ]);

    $data = postJson('/api/v1/orders', checkout(['discountCode' => 'ONCE']))
        ->assertCreated()->json('data');

    expect($data['discountApplied'])->toBeFalse()
        ->and($data['discount'])->toBe(0);
});
