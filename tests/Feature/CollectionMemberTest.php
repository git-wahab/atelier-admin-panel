<?php

use App\Models\Collection;
use App\Models\Product;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->collection = Collection::factory()->create(['name' => 'Winter Flight']);
});

/**
 * One row of the members form.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function memberRow(int|string $id, int $position, array $overrides = []): array
{
    return array_merge(['id' => $id, 'position' => $position], $overrides);
}

it('keeps a guest out of the members save', function () {
    auth()->logout();

    $this->put(route('admin.collections.members', $this->collection), ['members' => []])
        ->assertRedirect('/login');
});

it('saves the products in the order they were dragged into', function () {
    [$first, $second, $third] = Product::factory()->count(3)->create();

    $this->put(route('admin.collections.members', $this->collection), [
        'members' => [
            memberRow($third->id, 0),
            memberRow($first->id, 1),
            memberRow($second->id, 2),
        ],
    ])->assertRedirect()->assertSessionHas('status', 'Members saved. 3 products added.');

    expect($this->collection->fresh()->products->pluck('id')->all())
        ->toBe([$third->id, $first->id, $second->id]);
});

/*
 * The order written is the pivot's own, not the product's: the same product
 * holds a different place in each collection it sits in.
 */
it('keeps a separate order per collection', function () {
    $other = Collection::factory()->create();
    [$crane, $fox] = Product::factory()->count(2)->create();

    $this->put(route('admin.collections.members', $this->collection), [
        'members' => [memberRow($crane->id, 0), memberRow($fox->id, 1)],
    ])->assertSessionHasNoErrors();

    $this->put(route('admin.collections.members', $other), [
        'members' => [memberRow($fox->id, 0), memberRow($crane->id, 1)],
    ])->assertSessionHasNoErrors();

    expect($this->collection->fresh()->products->pluck('id')->all())->toBe([$crane->id, $fox->id])
        ->and($other->fresh()->products->pluck('id')->all())->toBe([$fox->id, $crane->id]);
});

it('drops only the pivot row when a product is removed', function () {
    $other = Collection::factory()->create();
    [$staying, $going] = Product::factory()->count(2)->create();

    foreach ([$this->collection, $other] as $collection) {
        $collection->products()->attach([$staying->id => ['position' => 0], $going->id => ['position' => 1]]);
    }

    $this->put(route('admin.collections.members', $this->collection), [
        'members' => [
            memberRow($staying->id, 0),
            memberRow($going->id, 1, ['remove' => '1']),
        ],
    ])->assertSessionHas(
        'status',
        'Members saved. 1 product removed.'
        .' Removing takes a product out of this collection only: it stays in the catalogue and in any other collection.',
    );

    expect($this->collection->fresh()->products->pluck('id')->all())->toBe([$staying->id])
        ->and($going->fresh())->not->toBeNull()
        ->and($other->fresh()->products->pluck('id')->all())->toBe([$staying->id, $going->id]);
});

it('counts what a save added and removed, in the plural it needs', function () {
    $products = Product::factory()->count(3)->create();
    $this->collection->products()->attach($products->pluck('id'), ['position' => 0]);

    $this->put(route('admin.collections.members', $this->collection), [
        'members' => [
            memberRow($products[0]->id, 0),
            memberRow($products[1]->id, 1, ['remove' => '1']),
            memberRow($products[2]->id, 2, ['remove' => '1']),
        ],
    ])->assertSessionHas(
        'status',
        'Members saved. 2 products removed.'
        .' Removing takes a product out of this collection only: it stays in the catalogue and in any other collection.',
    );

    $this->put(route('admin.collections.members', $this->collection), [
        'members' => [memberRow($products[0]->id, 0)],
    ])->assertSessionHas('status', 'Members saved.');
});

/*
 * A row on its way out is lifted out before any rule runs: it is a pivot row
 * about to go, and nothing about it is worth validating.
 */
it('counts a swap each way rather than netting it to nothing', function () {
    [$going, $coming] = Product::factory()->count(2)->create();
    $this->collection->products()->attach($going, ['position' => 0]);

    $this->put(route('admin.collections.members', $this->collection), [
        'members' => [
            memberRow($going->id, 0, ['remove' => '1']),
            memberRow($coming->id, 1),
        ],
    ])->assertSessionHas(
        'status',
        'Members saved. 1 product added, 1 product removed.'
        .' Removing takes a product out of this collection only: it stays in the catalogue and in any other collection.',
    );
});

it('saves a removal whose other fields are rubbish', function () {
    $product = Product::factory()->create();
    $this->collection->products()->attach($product, ['position' => 0]);

    $this->put(route('admin.collections.members', $this->collection), [
        'members' => [['id' => $product->id, 'position' => '', 'remove' => '1']],
    ])->assertSessionHasNoErrors();

    expect($this->collection->fresh()->products)->toBeEmpty();
});

it('refuses a row naming something that is not a product', function () {
    $this->put(route('admin.collections.members', $this->collection), [
        'members' => [memberRow(9999, 0)],
    ])->assertSessionHasErrors('members.0.id');
});

it('refuses a row naming a deleted product', function () {
    $product = Product::factory()->create();
    $product->delete();

    $this->put(route('admin.collections.members', $this->collection), [
        'members' => [memberRow($product->id, 0)],
    ])->assertSessionHasErrors('members.0.id');
});

/*
 * The pivot's own key will not hold a product twice, so a duplicate keeps its
 * first place rather than failing the whole save.
 */
it('keeps the first place when a product is named twice', function () {
    $product = Product::factory()->create();

    $this->put(route('admin.collections.members', $this->collection), [
        'members' => [memberRow($product->id, 0), memberRow($product->id, 7)],
    ])->assertSessionHasNoErrors();

    expect($this->collection->fresh()->products->first()->pivot->position)->toBe(0);
});

it('puts a message on the row it is about, past a row being removed', function () {
    [$going, $broken] = Product::factory()->count(2)->create();

    $this->put(route('admin.collections.members', $this->collection), [
        'members' => [
            memberRow($going->id, 0, ['remove' => '1']),
            memberRow($broken->id, -1),
        ],
    ])->assertSessionHasErrors('members.1.position');
});

it('offers the picker only products that are not already members', function () {
    $member = Product::factory()->create(['name' => 'Whispering Crane Bird', 'number' => '01']);
    $outsider = Product::factory()->create(['name' => 'Quiet Fox', 'number' => '02']);
    $this->collection->products()->attach($member, ['position' => 0]);

    $response = $this->get(route('admin.collections.edit', $this->collection))->assertOk();

    expect($response->viewData('available')->pluck('id')->all())->toBe([$outsider->id]);
    expect($response->getContent())
        ->toContain('02 — Quiet Fox')
        ->not->toContain('{&quot;id&quot;:'.$member->id);
});

/*
 * Alpine's x-model writes the component's value into the element when it
 * initialises, so a row whose state started empty would throw away the tick
 * the moment a save came back with an error.
 */
it('brings the rows back as they were submitted after a failed save', function () {
    [$picked, $going] = Product::factory()->count(2)->create();
    $this->collection->products()->attach($going, ['position' => 0]);

    $content = $this->followingRedirects()
        ->from(route('admin.collections.edit', $this->collection))
        ->put(route('admin.collections.members', $this->collection), [
            'members' => [
                memberRow($going->id, 0, ['remove' => '1']),
                // Invalid, so the whole submission comes back.
                memberRow($picked->id, -1),
            ],
        ])
        ->assertOk()
        ->getContent();

    expect($content)
        ->toContain('removed: true')
        // A product picked on screen but never stored is still a row.
        ->toContain('name="members[1][id]" value="'.$picked->id.'"');
});

it('reads back what the product end wrote, and writes what it reads', function () {
    $product = Product::factory()->create();

    $this->put(route('admin.products.update', $product), [
        ...$product->only([
            'name', 'name_lead', 'name_tail', 'number', 'position', 'fleece',
            'dot_hex', 'threads', 'short', 'description', 'motif', 'motif_note',
            'art_heading_lead', 'art_heading_tail', 'story',
            'close_heading_lead', 'close_heading_tail',
        ]),
        'price' => '120.00',
        'is_active' => '1',
        'collections' => [$this->collection->id],
    ])->assertSessionHasNoErrors();

    $rows = $this->get(route('admin.collections.edit', $this->collection))
        ->assertOk()
        ->viewData('collection')->products;

    expect($rows->pluck('id')->all())->toBe([$product->id]);

    $this->put(route('admin.collections.members', $this->collection), ['members' => []])
        ->assertSessionHasNoErrors();

    expect($product->fresh()->collections)->toBeEmpty();
});

it('says so plainly when a collection holds nothing yet', function () {
    $this->get(route('admin.collections.edit', $this->collection))
        ->assertOk()
        ->assertSee('No products in this collection yet.');
});

/*
 * A fieldset's min-inline-size is min-content, so without this it refuses to
 * shrink below the widest member row and holds the whole page open at phone
 * width. Pinned because nothing on the screen looks wrong until it is narrow.
 */
it('lets the members fieldset shrink below its rows', function () {
    $content = $this->get(route('admin.collections.edit', $this->collection))
        ->assertOk()
        ->getContent();

    expect($content)->toMatch('/<fieldset[^>]*class="min-w-0"/');
});

it('keeps the full product name reachable where the column clips it', function () {
    $product = Product::factory()->create([
        'number' => '03',
        'name' => 'The Extraordinarily Long Winter Crane Bird',
    ]);
    $this->collection->products()->attach($product, ['position' => 0]);

    $this->get(route('admin.collections.edit', $this->collection))
        ->assertOk()
        ->assertSee('title="03 — The Extraordinarily Long Winter Crane Bird"', escape: false);
});

/*
 * Alpine writes its own value into an `x-model` field on init, so a filter
 * seeded from nothing wipes what was typed the moment the page comes back with
 * an error — the one time the person is looking at the picker.
 */
it('gives the picker filter back after a failed save', function () {
    Product::factory()->create(['number' => '04', 'name' => 'Linen Shirt']);

    $this->from(route('admin.collections.edit', $this->collection))
        ->put(route('admin.collections.members', $this->collection), [
            'member_filter' => 'linen',
            'members' => [['id' => 999999, 'position' => 0]],
        ])
        ->assertSessionHasErrors('members.0.id');

    $content = $this->get(route('admin.collections.edit', $this->collection))
        ->assertOk()
        ->getContent();

    /*
     * Both copies: the field's own value, and the argument Alpine writes over
     * it a moment later. Matched on that one line rather than against the
     * whole page, so a failure prints the call and not the document.
     */
    preg_match('/x-data="collectionMembers\(.*/', $content, $call);

    expect($content)->toContain('id="member_filter"');
    expect($call[0] ?? '')->toContain("'linen'");
});
