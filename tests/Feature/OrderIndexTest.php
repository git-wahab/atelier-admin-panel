<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('keeps a guest out of the orders', function () {
    auth()->logout();

    $this->get(route('admin.orders.index'))->assertRedirect('/login');
});

/*
 * Awaiting Confirmation is the queue that needs work, so the screen opens on it
 * rather than on everything ever sold.
 */
it('opens on the queue that needs work', function () {
    $waiting = Order::factory()->create();
    Order::factory()->readyToDelivery()->create();
    Order::factory()->shipped()->create();

    $response = $this->get(route('admin.orders.index'))->assertOk();

    expect($response->viewData('orders')->pluck('id')->all())->toBe([$waiting->id]);
    expect($response->viewData('isDefaultView'))->toBeTrue();

    $response->assertSee('Awaiting Confirmation.', escape: false);
});

it('shows the rest when asked for every status', function () {
    Order::factory()->create();
    Order::factory()->readyToDelivery()->create();

    $response = $this->get(route('admin.orders.index', ['status' => 'all']))->assertOk();

    expect($response->viewData('orders')->count())->toBe(2);
    expect($response->viewData('isDefaultView'))->toBeFalse();
});

it('filters by one status', function () {
    Order::factory()->create();
    $paid = Order::factory()->readyToDelivery()->create();

    $ids = $this->get(route('admin.orders.index', ['status' => OrderStatus::ReadyToDelivery->value]))
        ->viewData('orders')->pluck('id')->all();

    expect($ids)->toBe([$paid->id]);
});

/*
 * A status arriving from the query string is untrusted input. An unknown one
 * falls back to the default rather than being passed to the query.
 */
it('ignores a status it does not recognise', function () {
    Order::factory()->create();

    $response = $this->get(route('admin.orders.index', ['status' => 'deleted']))->assertOk();

    expect($response->viewData('filters')['status'])->toBe(OrderStatus::AwaitingConfirmation->value);
});

it('searches by order number and by email', function () {
    $wanted = Order::factory()->create(['order_number' => 'AT-ABC123', 'email' => 'rosa@example.com']);
    Order::factory()->create(['order_number' => 'AT-ZZZ999', 'email' => 'nobody@example.com']);

    $byNumber = $this->get(route('admin.orders.index', ['q' => 'ABC123']))
        ->viewData('orders')->pluck('id')->all();
    expect($byNumber)->toBe([$wanted->id]);

    $byEmail = $this->get(route('admin.orders.index', ['q' => 'rosa@']))
        ->viewData('orders')->pluck('id')->all();
    expect($byEmail)->toBe([$wanted->id]);
});

it('filters by a date range, inclusive at both ends', function () {
    $early = Order::factory()->create(['created_at' => '2026-03-01 09:00:00']);
    $middle = Order::factory()->create(['created_at' => '2026-03-05 09:00:00']);
    $late = Order::factory()->create(['created_at' => '2026-03-09 09:00:00']);

    $ids = fn (array $query) => $this->get(route('admin.orders.index', $query + ['status' => 'all']))
        ->viewData('orders')->pluck('id')->all();

    expect($ids(['from' => '2026-03-05']))->toBe([$late->id, $middle->id]);
    expect($ids(['to' => '2026-03-05']))->toBe([$middle->id, $early->id]);
    expect($ids(['from' => '2026-03-01', 'to' => '2026-03-01']))->toBe([$early->id]);
});

/*
 * A filter nobody asked for is worse than none, so a date that will not parse
 * is dropped rather than guessed at.
 */
it('drops a date it cannot read', function () {
    Order::factory()->create();

    $response = $this->get(route('admin.orders.index', ['from' => 'last tuesday']))->assertOk();

    expect($response->viewData('filters'))->not->toHaveKey('from');
    expect($response->viewData('orders')->count())->toBe(1);
});

it('lists newest first', function () {
    $older = Order::factory()->create(['created_at' => now()->subDays(2)]);
    $newer = Order::factory()->create(['created_at' => now()->subDay()]);

    $ids = $this->get(route('admin.orders.index'))->viewData('orders')->pluck('id')->all();

    expect($ids)->toBe([$newer->id, $older->id]);
});

it('paginates at the panel default of twenty-five', function () {
    Order::factory()->count(26)->create();

    $orders = $this->get(route('admin.orders.index'))->viewData('orders');

    expect($orders->perPage())->toBe(25)
        ->and($orders->count())->toBe(25);
});

it('keeps every filter in the query string so the view is a sendable URL', function () {
    Order::factory()->count(26)->readyToDelivery()->create();

    $nextPage = $this->get(route('admin.orders.index', ['status' => 'ready_to_delivery', 'q' => '']))
        ->viewData('orders')->nextPageUrl();

    expect($nextPage)->toContain('status=ready_to_delivery')
        ->toContain('page=2')
        ->not->toContain('per_page');
});

it('totals the units on an order without a query per row', function () {
    $order = Order::factory()->create();
    OrderItem::factory()->for($order)->create(['qty' => 2]);
    OrderItem::factory()->for($order)->create(['qty' => 3]);

    $row = $this->get(route('admin.orders.index'))->viewData('orders')->first();

    expect((int) $row->item_count)->toBe(5);
});

it('shows the row as staff read it', function () {
    $order = Order::factory()->create([
        'order_number' => 'AT-ABC123',
        'first_name' => 'Rosa',
        'last_name' => 'Winter',
        'email' => 'rosa@example.com',
        'total_minor' => 24000,
    ]);
    OrderItem::factory()->for($order)->create(['qty' => 2]);

    $this->get(route('admin.orders.index'))
        ->assertOk()
        ->assertSee('AT-ABC123')
        ->assertSee('Rosa Winter')
        ->assertSee('mailto:rosa@example.com', escape: false)
        ->assertSee('$240.00')
        ->assertSee('Awaiting Confirmation');
});

it('says so plainly when the queue is clear, differently from no match', function () {
    $this->get(route('admin.orders.index'))
        ->assertOk()
        ->assertSee('Nothing is awaiting confirmation.');

    Order::factory()->readyToDelivery()->create();

    $this->get(route('admin.orders.index', ['status' => 'all', 'q' => 'nothing-matches']))
        ->assertOk()
        ->assertSee('No order matches these filters.');
});

it('offers every status plus a way to see them all', function () {
    $statuses = $this->get(route('admin.orders.index'))->viewData('statuses');

    expect($statuses)->toHaveKey('all')
        ->and(array_key_first($statuses))->toBe('all')
        ->and($statuses)->toHaveKey(OrderStatus::Refunded->value);
});
