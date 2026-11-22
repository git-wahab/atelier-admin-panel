<?php

use App\Models\Collection;
use App\Models\Product;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('lists every collection in position order, with no pagination', function () {
    Collection::factory()->create(['name' => 'Second', 'position' => 1]);
    Collection::factory()->create(['name' => 'First', 'position' => 0]);

    $response = $this->get(route('admin.collections.index'))->assertOk();

    expect($response->viewData('collections')->pluck('name')->all())->toBe(['First', 'Second']);
    expect($response->getContent())->not->toContain('Pagination');
});

it('counts the products in each collection', function () {
    $collection = Collection::factory()->create();
    $collection->products()->attach(Product::factory()->count(3)->create()->pluck('id'), ['position' => 0]);

    $counts = $this->get(route('admin.collections.index'))
        ->viewData('collections')
        ->pluck('products_count', 'name');

    expect($counts->first())->toBe(3);
});

it('says so plainly when there are none', function () {
    $this->get(route('admin.collections.index'))
        ->assertOk()
        ->assertSee('No collections yet.');
});

it('saves an order dragged into place', function () {
    $first = Collection::factory()->create(['position' => 0]);
    $second = Collection::factory()->create(['position' => 1]);

    $this->post(route('admin.collections.order'), [
        'collections' => [$second->id, $first->id],
    ])->assertRedirect();

    expect($first->fresh()->position)->toBe(1)
        ->and($second->fresh()->position)->toBe(0);
});

it('saves one position typed in', function () {
    $collection = Collection::factory()->create(['position' => 0, 'name' => 'Winter Flight']);

    $this->patch(route('admin.collections.position', $collection), ['position' => 4])
        ->assertRedirect()
        ->assertSessionHas('status', '“Winter Flight” moved to position 4.');

    expect($collection->fresh()->position)->toBe(4);
});

it('refuses an order naming something that is not a collection', function () {
    $this->post(route('admin.collections.order'), ['collections' => [9999]])
        ->assertSessionHasErrors('collections.0');
});

it('keeps a deleted collection out of the list', function () {
    $collection = Collection::factory()->create(['name' => 'Gone']);
    $collection->delete();

    $this->get(route('admin.collections.index'))->assertOk()->assertDontSee('Gone');
});
