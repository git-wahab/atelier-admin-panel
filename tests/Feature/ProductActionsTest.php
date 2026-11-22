<?php

use App\Models\Collection;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('applies each of the six reversible bulk actions', function () {
    $collection = Collection::factory()->create();
    $products = Product::factory()->count(2)->create(['is_active' => false, 'is_featured' => false]);
    $ids = $products->pluck('id')->all();

    $this->post(route('admin.products.bulk'), ['action' => 'activate', 'products' => $ids]);
    expect(Product::query()->where('is_active', true)->count())->toBe(2);

    $this->post(route('admin.products.bulk'), ['action' => 'deactivate', 'products' => $ids]);
    expect(Product::query()->where('is_active', false)->count())->toBe(2);

    Setting::put('featured_limit', 5);
    $this->post(route('admin.products.bulk'), ['action' => 'feature', 'products' => $ids]);
    expect(Product::query()->featured()->count())->toBe(2);

    $this->post(route('admin.products.bulk'), ['action' => 'unfeature', 'products' => $ids]);
    expect(Product::query()->featured()->count())->toBe(0);

    $this->post(route('admin.products.bulk'), [
        'action' => 'add_to_collection',
        'products' => $ids,
        'collection' => $collection->id,
    ]);
    expect($collection->products()->count())->toBe(2);

    $this->post(route('admin.products.bulk'), [
        'action' => 'remove_from_collection',
        'products' => $ids,
        'collection' => $collection->id,
    ]);
    expect($collection->products()->count())->toBe(0);
});

/*
 * Delete is not merely left out of the menu: a request naming it fails. A
 * destructive action that cannot be undone has no business being applied to
 * forty rows at once.
 */
it('refuses a bulk delete outright', function () {
    $product = Product::factory()->create();

    $this->post(route('admin.products.bulk'), [
        'action' => 'delete',
        'products' => [$product->id],
    ])->assertSessionHasErrors('action');

    expect(Product::query()->count())->toBe(1);
});

it('asks for a collection when the action needs one', function () {
    $product = Product::factory()->create();

    $this->post(route('admin.products.bulk'), [
        'action' => 'add_to_collection',
        'products' => [$product->id],
    ])->assertSessionHasErrors('collection');
});

it('refuses a bulk feature that would overfill the homepage, and says what to do', function () {
    Setting::put('featured_limit', 2);
    $products = Product::factory()->count(3)->create(['is_featured' => false]);

    $this->post(route('admin.products.bulk'), [
        'action' => 'feature',
        'products' => $products->pluck('id')->all(),
    ]);

    expect(Product::query()->featured()->count())->toBe(0);
    expect(session('error'))
        ->toContain('3 products on the homepage, which holds 2')
        ->toContain('one at a time');
});

it('features a product while the homepage has room', function () {
    Setting::put('featured_limit', 3);
    Product::factory()->featured()->create();
    $product = Product::factory()->create(['is_featured' => false]);

    $this->post(route('admin.products.feature', $product))->assertRedirect();

    expect($product->refresh()->is_featured)->toBeTrue();
});

/*
 * The homepage layout is built for a few large plates. Featuring past its
 * ceiling asks which to drop rather than quietly making the page longer than
 * it was designed to be.
 */
it('asks which to drop rather than growing the homepage', function () {
    Setting::put('featured_limit', 2);
    Product::factory()->featured()->count(2)->create();
    $wanted = Product::factory()->create(['is_featured' => false]);

    $this->post(route('admin.products.feature', $wanted))->assertRedirect();

    expect($wanted->refresh()->is_featured)->toBeFalse();
    expect(session('featured_conflict'))->toBe($wanted->id);
    expect(Product::query()->featured()->count())->toBe(2);
});

it('swaps one for another when told which to drop', function () {
    Setting::put('featured_limit', 2);
    $keeping = Product::factory()->featured()->create();
    $dropping = Product::factory()->featured()->create();
    $wanted = Product::factory()->create(['is_featured' => false]);

    $this->post(route('admin.products.feature', $wanted), ['drop' => $dropping->id]);

    expect($wanted->refresh()->is_featured)->toBeTrue();
    expect($dropping->refresh()->is_featured)->toBeFalse();
    expect($keeping->refresh()->is_featured)->toBeTrue();
    expect(Product::query()->featured()->count())->toBe(2);
});

it('shows the conflict question on the screen that asked it', function () {
    Setting::put('featured_limit', 1);
    Product::factory()->featured()->create(['name' => 'Already Featured']);
    $wanted = Product::factory()->create(['name' => 'Wants In', 'is_featured' => false]);

    $this->from(route('admin.products.index'))
        ->post(route('admin.products.feature', $wanted))
        ->assertRedirect(route('admin.products.index'));

    $this->followingRedirects()
        ->from(route('admin.products.index'))
        ->post(route('admin.products.feature', $wanted))
        ->assertOk()
        ->assertSee('The homepage already holds 1 designs')
        ->assertSee('Already Featured')
        ->assertSee('Drop this one');
});

it('unfeatures without asking anything', function () {
    $product = Product::factory()->featured()->create();

    $this->delete(route('admin.products.unfeature', $product));

    expect($product->refresh()->is_featured)->toBeFalse();
});

it('writes the order a run of rows was dragged into', function () {
    $first = Product::factory()->create(['position' => 0]);
    $second = Product::factory()->create(['position' => 1]);
    $third = Product::factory()->create(['position' => 2]);

    $this->post(route('admin.products.order'), [
        'products' => [$third->id, $first->id, $second->id],
    ])->assertRedirect();

    expect($third->refresh()->position)->toBe(0);
    expect($first->refresh()->position)->toBe(1);
    expect($second->refresh()->position)->toBe(2);
});

it('refuses an order naming a product that does not exist', function () {
    $product = Product::factory()->create(['position' => 5]);

    $this->post(route('admin.products.order'), ['products' => [$product->id, 9999]])
        ->assertSessionHasErrors('products.1');

    expect($product->refresh()->position)->toBe(5);
});

it('sets one position typed into the row', function () {
    $product = Product::factory()->create(['position' => 0]);

    $this->patch(route('admin.products.position', $product), ['position' => 7])
        ->assertRedirect();

    expect($product->refresh()->position)->toBe(7);
});

it('refuses a position outside the column it is stored in', function () {
    $product = Product::factory()->create(['position' => 3]);

    $this->patch(route('admin.products.position', $product), ['position' => 40000])
        ->assertSessionHasErrors('position');

    expect($product->refresh()->position)->toBe(3);
});
