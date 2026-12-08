<?php

use App\Enums\CancellationReason;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create(['name' => 'Rosa Winter']);
    $this->actingAs($this->user);
    $this->order = Order::factory()->create([
        'order_number' => 'AT-ABC123',
        'email' => 'customer@example.com',
        'first_name' => 'Ciara',
        'last_name' => 'McLaughlin',
        'address_line1' => '14 Harbour Row',
        'city' => 'Galway',
        'postcode' => 'H91 X4C2',
        'country' => 'Ireland',
        'subtotal_minor' => 24000,
        'shipping_minor' => 500,
        'total_minor' => 24500,
    ]);
});

it('keeps a guest out of an order', function () {
    auth()->logout();

    $this->get(route('admin.orders.show', $this->order))->assertRedirect('/login');
});

it('shows the four regions the screen is built from', function () {
    OrderItem::factory()->for($this->order)->create([
        'product_name' => 'Whispering Crane Bird',
        'product_slug' => 'whispering-crane-bird',
        'size' => 'M',
        'unit_price_minor' => 12000,
        'qty' => 2,
        'line_total_minor' => 24000,
    ]);

    $this->get(route('admin.orders.show', $this->order))
        ->assertOk()
        ->assertSee('AT-ABC123')
        ->assertSee('Awaiting Confirmation')
        ->assertSee('Items')
        ->assertSee('Whispering Crane Bird')
        ->assertSee('$120.00')
        ->assertSee('Totals')
        ->assertSee('$245.00')
        ->assertSee('Customer and delivery')
        ->assertSee('mailto:customer@example.com', escape: false)
        ->assertSee('14 Harbour Row')
        ->assertSee('History');
});

/*
 * The items are the order's own rows, not live product data. Staff have to be
 * told that, or a price changed since reads as a bug in the order.
 */
it('says the item rows are historical', function () {
    $this->get(route('admin.orders.show', $this->order))
        ->assertOk()
        ->assertSee('not live product data', escape: false);
});

it('offers only the moves that are legal from here', function () {
    $this->get(route('admin.orders.show', $this->order))
        ->assertOk()
        ->assertSee('Confirm order')
        ->assertSee('Cancel this order')
        ->assertDontSee('Mark shipped')
        ->assertDontSee('>Refund', escape: false);

    $paid = Order::factory()->readyToDelivery()->create();

    $this->get(route('admin.orders.show', $paid))
        ->assertOk()
        ->assertSee('Mark shipped')
        ->assertDontSee('>Refund', escape: false)
        ->assertDontSee('Confirm order');

    $cancelled = Order::factory()->cancelled()->create();

    $this->get(route('admin.orders.show', $cancelled))
        ->assertOk()
        ->assertSee('is finished: there is no status left to move it to.');
});

it('confirms an order', function () {
    $this->post(route('admin.orders.confirm', $this->order))
        ->assertRedirect()
        ->assertSessionHas('status', 'Order confirmed.');

    expect($this->order->fresh()->status)->toBe(OrderStatus::ReadyToDelivery);
});

/*
 * A state machine guarded only by which buttons render is not guarded at all,
 * so the endpoint has to refuse what the screen merely hides.
 */
it('refuses a move that is not legal, with a message rather than a crash', function () {
    $shipped = Order::factory()->shipped()->create();

    $this->post(route('admin.orders.confirm', $shipped))
        ->assertRedirect()
        ->assertSessionHas('error', fn (string $message) => str_contains($message, 'Shipped')
            && str_contains($message, 'cannot be marked Ready to Delivery'));

    expect($shipped->fresh()->status)->toBe(OrderStatus::Shipped);
});

it('requires a carrier and a tracking number to mark an order shipped', function () {
    $paid = Order::factory()->readyToDelivery()->create();

    $this->post(route('admin.orders.ship', $paid), ['tracking_carrier' => '', 'tracking_number' => ''])
        ->assertSessionHasErrors(['tracking_carrier', 'tracking_number']);

    expect($paid->fresh()->status)->toBe(OrderStatus::ReadyToDelivery);

    $this->post(route('admin.orders.ship', $paid), [
        'tracking_carrier' => 'Royal Mail',
        'tracking_number' => 'RM123456789GB',
    ])->assertSessionHas('status', 'Marked shipped with Royal Mail, tracking RM123456789GB.');

    expect($paid->fresh())
        ->status->toBe(OrderStatus::Shipped)
        ->tracking_carrier->toBe('Royal Mail')
        ->tracking_number->toBe('RM123456789GB');
});

it('allows staff to record delivery only after dispatch', function () {
    $this->post(route('admin.orders.confirm', $this->order))->assertSessionHas('status', 'Order confirmed.');

    $this->post(route('admin.orders.deliver', $this->order))->assertSessionHas('error');
    expect($this->order->fresh()->status)->toBe(OrderStatus::ReadyToDelivery);

    $this->post(route('admin.orders.ship', $this->order), [
        'tracking_carrier' => 'Royal Mail',
        'tracking_number' => 'RM123456789GB',
    ])->assertRedirect();

    expect($this->order->fresh()->status)->toBe(OrderStatus::Shipped)
        ->and($this->order->fresh()->paid_at)->toBeNull();

    $this->get(route('admin.orders.show', $this->order))->assertOk()->assertSee('Mark delivered');

    $this->post(route('admin.orders.deliver', $this->order))->assertSessionHas('status', 'Marked delivered.');
    $this->post(route('admin.orders.deliver', $this->order))->assertSessionHas('error');

    $delivered = $this->order->fresh();
    expect($delivered->status)->toBe(OrderStatus::Delivered)
        ->and($delivered->delivered_at)->not->toBeNull()
        ->and($delivered->paid_at->eq($delivered->delivered_at))->toBeTrue();

    expect($delivered->statusEvents()->orderBy('id')->pluck('to_status')->all())
        ->toBe(['ready_to_delivery', 'shipped', 'delivered']);

    $this->postJson(route('api.orders.lookup'), [
        'orderNumber' => $delivered->order_number,
        'email' => $delivered->email,
    ])->assertOk()
        ->assertJsonPath('data.status', 'delivered')
        ->assertJsonPath('data.deliveredAt', $delivered->delivered_at->toIso8601ZuluString());
});

it('keeps guests out of the staff delivery action', function () {
    $order = Order::factory()->shipped()->create();
    auth()->logout();

    $this->post(route('admin.orders.deliver', $order))->assertRedirect('/login');

    expect($order->fresh()->status)->toBe(OrderStatus::Shipped);
});

it('requires a reason to cancel, and puts the units back', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->for($product)->create(['size' => 'M', 'stock' => 1]);
    OrderItem::factory()->for($this->order)->create(['product_variant_id' => $variant->id, 'qty' => 2]);

    $this->post(route('admin.orders.cancel', $this->order), ['reason' => ''])
        ->assertSessionHasErrors('reason');

    expect($this->order->fresh()->status)->toBe(OrderStatus::AwaitingConfirmation);

    $this->post(route('admin.orders.cancel', $this->order), [
        'reason' => CancellationReason::NoConfirmation->value,
        'cancel_note' => 'Two reminders sent, no reply.',
    ])->assertSessionHas('status', 'Cancelled. Its units are back in stock.');

    expect($this->order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($variant->fresh()->stock)->toBe(3);

    $event = $this->order->statusEvents()->latest('id')->first();

    expect($event->reason)->toBe(CancellationReason::NoConfirmation->value)
        ->and($event->note)->toBe('Two reminders sent, no reply.')
        ->and($event->user_id)->toBe($this->user->id);
});

it('refuses a refund larger than the order total', function () {
    $paid = Order::factory()->delivered()->create(['total_minor' => 24500]);

    $this->post(route('admin.orders.refund', $paid), ['amount' => '300.00'])
        ->assertSessionHasErrors(['amount' => 'A refund cannot exceed the order total of $245.00.']);

    expect($paid->fresh()->status)->toBe(OrderStatus::Delivered);
});

it('refunds, and says plainly that nothing was restocked', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->for($product)->create(['size' => 'M', 'stock' => 1]);
    $paid = Order::factory()->delivered()->create(['total_minor' => 24500]);
    OrderItem::factory()->for($paid)->create(['product_variant_id' => $variant->id, 'qty' => 2]);

    $this->post(route('admin.orders.refund', $paid), ['amount' => '120.00'])
        ->assertSessionHas('status', fn (string $message) => str_contains($message, 'Refunded $120.00.')
            && str_contains($message, 'Nothing was restocked'));

    expect($paid->fresh())
        ->status->toBe(OrderStatus::Refunded)
        ->refunded_minor->toBe(12000);

    expect($variant->fresh()->stock)->toBe(1);
});

it('saves and clears the staff note', function () {
    $this->put(route('admin.orders.note', $this->order), ['admin_note' => 'Called, posting a cheque.'])
        ->assertSessionHas('status', 'Note saved.');

    expect($this->order->fresh()->admin_note)->toBe('Called, posting a cheque.');

    $this->put(route('admin.orders.note', $this->order), ['admin_note' => '   '])
        ->assertSessionHas('status', 'Note cleared.');

    expect($this->order->fresh()->admin_note)->toBeNull();
});

it('shows staff names and preserves legacy labels in the timeline', function () {
    $this->order->confirm($this->user);
    $this->order->statusEvents()->create([
        'from_status' => 'awaiting_payment',
        'to_status' => 'paid',
        'user_id' => null,
    ]);

    $this->get(route('admin.orders.show', $this->order))
        ->assertOk()
        ->assertSee('Rosa Winter')
        ->assertSee('the storefront')
        ->assertSee('Awaiting payment')
        ->assertSee('Paid');
});

it('lists other orders from the same address and nobody else’s', function () {
    $sameAddress = Order::factory()->create([
        'email' => 'customer@example.com',
        'order_number' => 'AT-SAME01',
    ]);
    Order::factory()->create(['email' => 'someone@example.com', 'order_number' => 'AT-OTHER1']);

    $response = $this->get(route('admin.orders.show', $this->order))->assertOk();

    expect($response->viewData('otherOrders')->pluck('id')->all())->toBe([$sameAddress->id]);

    $response->assertSee('AT-SAME01')->assertDontSee('AT-OTHER1');
});

/*
 * A dialog that came back with errors has to be open, or the messages sit
 * behind a panel nobody can see.
 */
it('reopens the dialog whose save failed', function () {
    $paid = Order::factory()->readyToDelivery()->create();

    $content = $this->followingRedirects()
        ->from(route('admin.orders.show', $paid))
        ->post(route('admin.orders.ship', $paid), ['tracking_carrier' => '', 'tracking_number' => ''])
        ->assertOk()
        ->getContent();

    expect($content)->toContain('x-data="{ open: true }"');
});

it('holds the staff note out of every public shape', function () {
    $this->order->update(['admin_note' => 'Not for the customer.']);

    expect($this->order->fresh()->toArray())->not->toHaveKey('admin_note');
});
