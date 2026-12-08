<?php

use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('counts what needs attention', function () {
    Order::factory()->count(2)->create();
    Order::factory()->readyToDelivery()->count(3)->create();
    Order::factory()->shipped()->create();
    ContactMessage::factory()->count(4)->create();
    ContactMessage::factory()->handled()->create();

    $response = $this->get('/admin')->assertOk();

    expect($response->viewData('awaitingConfirmation'))->toBe(2);
    expect($response->viewData('readyToDelivery'))->toBe(3);
    expect($response->viewData('newMessages'))->toBe(4);
});

it('lists only the sizes at or below the threshold', function () {
    Setting::put('low_stock_threshold', 2);

    $product = Product::factory()->create();
    $low = ProductVariant::factory()->for($product)->create(['size' => 'S', 'stock' => 1]);
    $atThreshold = ProductVariant::factory()->for($product)->create(['size' => 'M', 'stock' => 2]);
    ProductVariant::factory()->for($product)->create(['size' => 'L', 'stock' => 3]);

    $response = $this->get('/admin')->assertOk();

    expect($response->viewData('lowStockCount'))->toBe(2);
    expect($response->viewData('lowStockVariants')->pluck('id')->all())
        ->toEqualCanonicalizing([$low->id, $atThreshold->id]);
});

it('ignores sizes belonging to an inactive product', function () {
    Setting::put('low_stock_threshold', 2);

    $hidden = Product::factory()->create(['is_active' => false]);
    ProductVariant::factory()->for($hidden)->create(['stock' => 0]);

    expect($this->get('/admin')->viewData('lowStockCount'))->toBe(0);
});

it('counts revenue from money that arrived, and not from money sent back', function () {
    Order::factory()->delivered()->create(['total_minor' => 5000]);
    Order::factory()->shipped()->create(['total_minor' => 3000]);
    Order::factory()->refunded()->create(['total_minor' => 9900]);
    Order::factory()->create(['total_minor' => 7700]);

    expect($this->get('/admin')->viewData('revenueThisWeek'))->toBe(5000);
});

it('leaves out an order paid longer ago than the window', function () {
    Order::factory()->delivered()->create([
        'total_minor' => 5000,
        'paid_at' => now()->subDays(8),
    ]);

    expect($this->get('/admin')->viewData('revenueThisWeek'))->toBe(0);
});

it('renders the screen with nothing in it yet', function () {
    $this->get('/admin')
        ->assertOk()
        ->assertSee('Every size is above the threshold.')
        ->assertSee('No orders yet.');
});

it('shows an order number and its status', function () {
    $order = Order::factory()->readyToDelivery()->create(['total_minor' => 12345]);

    $this->get('/admin')
        ->assertOk()
        ->assertSee($order->order_number)
        ->assertSee('Ready to Delivery')
        ->assertSee('123.45');
});

/*
 * The panel reads on a phone by turning the sidebar into a top bar with the
 * same markup, not by rendering a second copy of the nav behind a toggle. One
 * nav means one list of modules, which cannot drift out of step with itself.
 */
it('renders one navigation landmark, not a second copy for small screens', function () {
    $html = $this->get('/admin')->assertOk()->getContent();

    expect(substr_count($html, '<nav'))->toBe(1);
    expect(substr_count($html, 'aria-current="page"'))->toBe(1);
});

it('gives the panel one main landmark and one first-level heading', function () {
    $html = $this->get('/admin')->assertOk()->getContent();

    expect(substr_count($html, '<main'))->toBe(1);
    expect(substr_count($html, '<h1'))->toBe(1);
});

/*
 * A count nobody can act on is decoration, so each figure opens the list it
 * counts.
 */
it('links each count to the list it counts', function () {
    $product = Product::factory()->create(['name' => 'Whispering Crane Bird']);
    ProductVariant::factory()->for($product)->create(['size' => 'S', 'stock' => 0]);

    $this->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee(route('admin.orders.index', ['status' => 'awaiting_confirmation']), escape: false)
        ->assertSee(route('admin.orders.index', ['status' => 'ready_to_delivery']), escape: false)
        ->assertSee(route('admin.messages.index', ['status' => 'new']), escape: false)
        ->assertSee(route('admin.products.edit', $product), escape: false);
});

/*
 * Low stock is the one figure that stays plain text. It counts sizes under the
 * threshold; the catalogue filters whole products by in or out of stock, so a
 * link would open a list whose number disagrees with the one clicked.
 */
it('leaves the low stock count unlinked', function () {
    $product = Product::factory()->create();
    ProductVariant::factory()->for($product)->create(['size' => 'S', 'stock' => 1]);

    $this->get(route('admin.dashboard'))
        ->assertOk()
        ->assertDontSee(route('admin.products.index', ['stock' => 'out']), escape: false);
});
