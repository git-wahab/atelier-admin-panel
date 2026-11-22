<?php

use App\Models\Order;
use App\Models\OrderItem;

use function Pest\Laravel\postJson;

function placedOrder(array $overrides = []): Order
{
    $order = Order::factory()->create([
        'order_number' => 'AT-7F3K2Q',
        'email' => 'ada@example.com',
        ...$overrides,
    ]);

    OrderItem::factory()->for($order)->create();

    return $order;
}

it('finds an order when the number and the address match the same record', function () {
    placedOrder();

    $data = postJson('/api/v1/orders/lookup', [
        'orderNumber' => 'AT-7F3K2Q',
        'email' => 'ada@example.com',
    ])->assertOk()->json('data');

    expect($data['orderNumber'])->toBe('AT-7F3K2Q')
        ->and($data['items'])->toHaveCount(1)
        ->and($data)->toHaveKeys(['shippedAt', 'trackingCarrier', 'trackingNumber']);
});

it('accepts the number and address as the customer has them written down', function () {
    placedOrder();

    postJson('/api/v1/orders/lookup', [
        'orderNumber' => ' at-7f3k2q ',
        'email' => ' Ada@Example.com ',
    ])->assertOk();
});

it('answers one generic 404 for a wrong number, a wrong address and both', function () {
    placedOrder();

    $wrongEmail = postJson('/api/v1/orders/lookup', [
        'orderNumber' => 'AT-7F3K2Q',
        'email' => 'eve@example.com',
    ])->assertNotFound();

    $wrongNumber = postJson('/api/v1/orders/lookup', [
        'orderNumber' => 'AT-000000',
        'email' => 'ada@example.com',
    ])->assertNotFound();

    $neither = postJson('/api/v1/orders/lookup', [
        'orderNumber' => 'AT-000000',
        'email' => 'eve@example.com',
    ])->assertNotFound();

    /*
     * The three must be indistinguishable. A different message for a wrong
     * address would confirm the order number exists, which is exactly the
     * signal somebody enumerating numbers is looking for.
     */
    expect($wrongEmail->json('message'))
        ->toBe($wrongNumber->json('message'))
        ->toBe($neither->json('message'));
});

it('shows the tracking details once the parcel has moved', function () {
    placedOrder([
        'status' => 'shipped',
        'shipped_at' => now(),
        'tracking_carrier' => 'Royal Mail',
        'tracking_number' => 'RM123',
    ]);

    $data = postJson('/api/v1/orders/lookup', [
        'orderNumber' => 'AT-7F3K2Q',
        'email' => 'ada@example.com',
    ])->assertOk()->json('data');

    expect($data['trackingCarrier'])->toBe('Royal Mail')
        ->and($data['trackingNumber'])->toBe('RM123')
        ->and($data['shippedAt'])->not->toBeNull();
});

it('never serialises the shops own notes about an order', function () {
    placedOrder(['admin_note' => 'Customer rang twice', 'user_agent' => 'Mozilla/5.0']);

    $data = postJson('/api/v1/orders/lookup', [
        'orderNumber' => 'AT-7F3K2Q',
        'email' => 'ada@example.com',
    ])->assertOk()->json('data');

    expect($data)->not->toHaveKeys(['adminNote', 'admin_note', 'ipHash', 'ip_hash', 'userAgent']);
    expect(json_encode($data))->not->toContain('Customer rang twice');
});

it('requires both halves of the credential', function () {
    postJson('/api/v1/orders/lookup', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['orderNumber', 'email']);
});
