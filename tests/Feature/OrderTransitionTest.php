<?php

use App\Enums\CancellationReason;
use App\Enums\OrderStatus;
use App\Enums\StockAdjustmentReason;
use App\Exceptions\IllegalOrderTransition;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;

function variantWithStock(int $stock): ProductVariant
{
    return ProductVariant::factory()
        ->for(Product::factory())
        ->create(['stock' => $stock, 'size' => 'M', 'price_minor' => 12000]);
}

it('generates an order number that cannot be walked', function () {
    $numbers = collect(range(1, 50))->map(fn () => Order::generateOrderNumber());

    $numbers->each(fn (string $number) => expect($number)->toMatch('/^AT-[0-9A-HJKMNP-TV-Z]{6}$/'));

    expect($numbers->duplicates())->toBeEmpty();
});

it('excludes the glyphs that are misread aloud', function () {
    $numbers = collect(range(1, 200))->map(fn () => Order::generateOrderNumber())->implode('');

    expect($numbers)->not->toContain('I')
        ->and($numbers)->not->toContain('L')
        ->and($numbers)->not->toContain('O')
        ->and($numbers)->not->toContain('U');
});

it('confirms an order and records who did it', function () {
    $staff = User::factory()->create();
    $order = Order::factory()->create();

    $event = $order->confirm($staff);

    expect($order->fresh()->status)->toBe(OrderStatus::ReadyToDelivery)
        ->and($order->fresh()->paid_at)->toBeNull()
        ->and($event->from_status)->toBe('awaiting_confirmation')
        ->and($event->to_status)->toBe('ready_to_delivery')
        ->and($event->user_id)->toBe($staff->getKey());
});

it('rejects a transition the lifecycle does not allow', function () {
    $order = Order::factory()->create();

    expect(fn () => $order->transitionTo(OrderStatus::Shipped))
        ->toThrow(IllegalOrderTransition::class);

    expect($order->fresh()->status)->toBe(OrderStatus::AwaitingConfirmation);
});

it('rejects a second confirmation', function () {
    $order = Order::factory()->readyToDelivery()->create();

    expect(fn () => $order->confirm())->toThrow(IllegalOrderTransition::class);

    expect($order->statusEvents()->count())->toBe(0);
});

it('refuses to mark an order shipped without a carrier and tracking number', function () {
    $order = Order::factory()->readyToDelivery()->create();

    expect(fn () => $order->markShipped('', '1Z999'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $order->markShipped('Royal Mail', '  '))->toThrow(InvalidArgumentException::class);

    expect($order->fresh()->status)->toBe(OrderStatus::ReadyToDelivery);
});

it('stores the carrier and tracking number when marking shipped', function () {
    $order = Order::factory()->readyToDelivery()->create();

    $order->markShipped('Royal Mail', 'AB123456789GB');

    expect($order->fresh()->status)->toBe(OrderStatus::Shipped)
        ->and($order->fresh()->tracking_carrier)->toBe('Royal Mail')
        ->and($order->fresh()->tracking_number)->toBe('AB123456789GB')
        ->and($order->fresh()->shipped_at)->not->toBeNull();
});

it('requires a reason to cancel', function () {
    $order = Order::factory()->create();

    expect(fn () => $order->transitionTo(OrderStatus::Cancelled))
        ->toThrow(InvalidArgumentException::class);
});

it('returns units to stock when an order is cancelled', function () {
    $variant = variantWithStock(8);
    $order = Order::factory()->forVariant($variant, 2)->create();

    $order->cancel(CancellationReason::NoConfirmation);

    expect($variant->fresh()->stock)->toBe(10)
        ->and($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($order->fresh()->cancelled_at)->not->toBeNull();
});

it('writes a stock adjustment for the restock rather than moving the count silently', function () {
    $variant = variantWithStock(8);
    $order = Order::factory()->forVariant($variant, 2)->create();

    $order->cancel(CancellationReason::OutOfStock);

    $adjustment = $variant->stockAdjustments()->sole();

    expect($adjustment->reason)->toBe(StockAdjustmentReason::OrderCancelled)
        ->and($adjustment->stock_before)->toBe(8)
        ->and($adjustment->stock_after)->toBe(10)
        ->and($adjustment->delta)->toBe(2)
        ->and($adjustment->order_id)->toBe($order->getKey());
});

it('credits stock once, so a repeated cancel cannot double it', function () {
    $variant = variantWithStock(8);
    $order = Order::factory()->forVariant($variant, 2)->create();

    $order->cancel(CancellationReason::CustomerRequest);

    expect(fn () => $order->cancel(CancellationReason::CustomerRequest))
        ->toThrow(IllegalOrderTransition::class);

    expect($variant->fresh()->stock)->toBe(10)
        ->and($variant->stockAdjustments()->count())->toBe(1);
});

it('records the cancellation reason on the audit row', function () {
    $order = Order::factory()->create();

    $event = $order->cancel(CancellationReason::FraudSuspected, note: 'Card reported stolen.');

    expect($event->reason)->toBe('fraud_suspected')
        ->and($event->note)->toBe('Card reported stolen.');
});

it('skips a line whose variant is gone and says so in the audit trail', function () {
    $variant = variantWithStock(8);
    $order = Order::factory()->forVariant($variant, 2)->create();

    OrderItem::factory()->orphaned()->for($order)->create([
        'product_slug' => 'retired-design',
        'size' => 'L',
        'qty' => 3,
    ]);

    $event = $order->cancel(CancellationReason::OutOfStock);

    expect($variant->fresh()->stock)->toBe(10)
        ->and($event->note)->toContain('retired-design')
        ->and($event->note)->toContain('Not restocked')
        ->and($variant->stockAdjustments()->count())->toBe(1);
});

it('does not restock a refund, because a returned garment may not be resellable', function () {
    $variant = variantWithStock(8);
    $order = Order::factory()->delivered()->forVariant($variant, 2)->create();

    $order->refund(12000);

    expect($variant->fresh()->stock)->toBe(8)
        ->and($variant->stockAdjustments()->count())->toBe(0)
        ->and($order->fresh()->status)->toBe(OrderStatus::Refunded)
        ->and($order->fresh()->refunded_minor)->toBe(12000);
});

it('refuses a refund above the order total', function () {
    $order = Order::factory()->delivered()->create(['total_minor' => 12000]);

    expect(fn () => $order->refund(12001))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $order->refund(0))->toThrow(InvalidArgumentException::class);
});

it('treats cancelled and refunded as terminal', function () {
    expect(OrderStatus::Cancelled->allowedTransitions())->toBe([])
        ->and(OrderStatus::Refunded->allowedTransitions())->toBe([]);

    $cancelled = Order::factory()->cancelled()->create();

    expect(fn () => $cancelled->confirm())->toThrow(IllegalOrderTransition::class);
});

it('allows only confirmation or cancellation while awaiting confirmation', function () {
    expect(OrderStatus::AwaitingConfirmation->allowedTransitions())
        ->toBe([OrderStatus::ReadyToDelivery, OrderStatus::Cancelled]);
});

it('groups a repeat customer by email address', function () {
    $order = Order::factory()->create(['email' => 'ada@example.com']);
    Order::factory()->count(2)->create(['email' => 'ada@example.com']);
    Order::factory()->create(['email' => 'someone@example.com']);

    expect($order->otherOrdersFromSameEmail()->count())->toBe(2);
});

it('keeps staff-only fields out of the array form', function () {
    $order = Order::factory()->create(['admin_note' => 'Called twice, no answer.']);

    expect($order->toArray())->not->toHaveKeys(['admin_note', 'ip_hash', 'user_agent']);
});
