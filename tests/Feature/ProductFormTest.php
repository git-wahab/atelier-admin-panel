<?php

use App\Models\Collection;
use App\Models\Product;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

/**
 * @return array<string, mixed>
 */
function productPayload(array $overrides = []): array
{
    return array_merge([
        'slug' => 'whispering-crane-bird',
        'name' => 'Whispering Crane Bird',
        'name_lead' => 'Whispering Crane',
        'name_tail' => 'Bird',
        'number' => '01',
        'position' => 0,
        'is_active' => '1',
        'published_at' => null,
        'price' => '120.00',
        'fleece' => 'Ivory',
        'dot_hex' => '#B87333',
        'threads' => 'Blue, silver, copper-rose',
        'short' => 'A short line.',
        'description' => 'A longer paragraph.',
        'motif' => 'Grus',
        'motif_note' => 'A note about the motif.',
        'art_heading_lead' => 'The artwork',
        'art_heading_tail' => 'behind it',
        'story' => 'The story.',
        'close_heading_lead' => 'Wear it',
        'close_heading_tail' => 'well',
    ], $overrides);
}

it('shows the five fieldsets the data is grouped into', function () {
    $this->get(route('admin.products.create'))
        ->assertOk()
        ->assertSee('Identity')
        ->assertSee('Commerce')
        ->assertSee('Materials')
        ->assertSee('Copy')
        ->assertSee('Placement')
        ->assertSee('<legend', escape: false);
});

it('creates a product and sends you on to add its sizes', function () {
    $this->post(route('admin.products.store'), productPayload())
        ->assertRedirect(route('admin.products.edit', Product::query()->first()));

    $product = Product::query()->first();

    expect($product->name)->toBe('Whispering Crane Bird');
    expect($product->slug)->toBe('whispering-crane-bird');
    expect(session('status'))->toContain('sizes and images');
});

/*
 * A decimal is what a person types; minor units are what is stored. A float
 * must never reach a stored total.
 */
it('stores a typed decimal price as minor units', function () {
    $this->post(route('admin.products.store'), productPayload(['price' => '129.99']));

    expect(Product::query()->first()->price_minor)->toBe(12999);
    expect(Product::query()->first()->price_minor)->toBeInt();
});

it('rounds a half penny the same way on every machine', function () {
    $this->post(route('admin.products.store'), productPayload(['price' => '120.005']));

    expect(Product::query()->first()->price_minor)->toBe(12001);
});

/*
 * The rendered heading has to reconstruct the full name exactly, or the page
 * title and the product's name silently disagree.
 */
it('refuses a lead and tail that do not rebuild the name', function () {
    $this->post(route('admin.products.store'), productPayload([
        'name' => 'Whispering Crane Bird',
        'name_lead' => 'Whispering',
        'name_tail' => 'Bird',
    ]))->assertSessionHasErrors('name_lead');

    expect(Product::query()->count())->toBe(0);
});

it('says what the mismatched heading currently reads', function () {
    $this->followingRedirects()
        ->from(route('admin.products.create'))
        ->post(route('admin.products.store'), productPayload([
            'name' => 'Whispering Crane Bird',
            'name_lead' => 'Whispering',
            'name_tail' => 'Bird',
        ]))
        ->assertOk()
        ->assertSee('“Whispering Bird”', escape: false);
});

it('accepts a name with no tail at all', function () {
    $this->post(route('admin.products.store'), productPayload([
        'name' => 'Solo',
        'name_lead' => 'Solo',
        'name_tail' => null,
    ]))->assertSessionHasNoErrors();

    expect(Product::query()->first()->name)->toBe('Solo');
});

it('insists the thread swatch is a six-digit hex colour', function () {
    $this->post(route('admin.products.store'), productPayload(['dot_hex' => 'copper']))
        ->assertSessionHasErrors('dot_hex');

    $this->post(route('admin.products.store'), productPayload(['dot_hex' => '#B87333']))
        ->assertSessionHasNoErrors();
});

it('insists a slug is lowercase words joined by single hyphens', function () {
    foreach (['Whispering Crane', 'whispering--crane', '-whispering', 'whispering_crane'] as $bad) {
        $this->post(route('admin.products.store'), productPayload(['slug' => $bad]))
            ->assertSessionHasErrors('slug');
    }
});

it('keeps slug and number unique across the catalogue', function () {
    Product::factory()->create(['slug' => 'taken', 'number' => '09']);

    $this->post(route('admin.products.store'), productPayload(['slug' => 'taken']))
        ->assertSessionHasErrors('slug');

    $this->post(route('admin.products.store'), productPayload(['number' => '09']))
        ->assertSessionHasErrors('number');
});

/*
 * Changing a slug breaks the live URL and every link to it, so it is locked
 * after the first save and unlocking is a deliberate separate tick.
 */
it('ignores a slug change that was not deliberately unlocked', function () {
    $product = Product::factory()->create(['slug' => 'original-slug']);

    $this->put(route('admin.products.update', $product), productPayload([
        'slug' => 'a-new-slug',
        'number' => $product->number,
    ]))->assertSessionHasNoErrors();

    expect($product->refresh()->slug)->toBe('original-slug');
});

it('changes the slug when the lock is deliberately lifted', function () {
    $product = Product::factory()->create(['slug' => 'original-slug']);

    $this->put(route('admin.products.update', $product), productPayload([
        'slug' => 'a-new-slug',
        'number' => $product->number,
        'unlock_slug' => '1',
    ]))->assertSessionHasNoErrors();

    expect($product->refresh()->slug)->toBe('a-new-slug');
});

it('warns on the form what changing the slug costs', function () {
    $product = Product::factory()->create();

    $this->get(route('admin.products.edit', $product))
        ->assertOk()
        ->assertSee('stops working')
        ->assertSee('Nothing redirects the old address.');
});

it('sets collection membership from the ticked boxes', function () {
    $first = Collection::factory()->create();
    $second = Collection::factory()->create();
    Collection::factory()->create();

    $this->post(route('admin.products.store'), productPayload([
        'collections' => [$second->id, $first->id],
    ]));

    expect(Product::query()->first()->collections->pluck('id')->sort()->values()->all())
        ->toBe(collect([$first->id, $second->id])->sort()->values()->all());
});

/*
 * `collection_product.position` is the product's rank inside one collection,
 * which only that collection's own screen can set. Read as an index into the
 * ticked list it stamped a name-ordered number over an order somebody had
 * arranged by hand: one ordinary product save put every member at 0.
 */
it('leaves each collection’s running order alone when a product is saved', function () {
    $collection = Collection::factory()->create();
    $first = Product::factory()->create();
    $second = Product::factory()->create();

    $collection->products()->attach([
        $first->id => ['position' => 0],
        $second->id => ['position' => 1],
    ]);

    $this->put(route('admin.products.update', $second), productPayload([
        'slug' => $second->slug,
        'name' => $second->name,
        'name_lead' => $second->name_lead,
        'name_tail' => $second->name_tail,
        'number' => $second->number,
        'collections' => [$collection->id],
    ]))->assertSessionHasNoErrors();

    // Asserted on the stored position, not only the order it reads back in:
    // under the old arithmetic both members sat at 0 and the order that came
    // back was whatever the database happened to return.
    expect($second->fresh()->collections->first()->pivot->position)->toBe(1)
        ->and($collection->fresh()->products->pluck('id')->all())->toBe([$first->id, $second->id]);
});

it('puts a product joining a collection at the end of it', function () {
    $collection = Collection::factory()->create();
    $sitting = Product::factory()->create();
    $collection->products()->attach($sitting, ['position' => 3]);

    $joining = Product::factory()->create();

    $this->put(route('admin.products.update', $joining), productPayload([
        'slug' => $joining->slug,
        'name' => $joining->name,
        'name_lead' => $joining->name_lead,
        'name_tail' => $joining->name_tail,
        'number' => $joining->number,
        'collections' => [$collection->id],
    ]))->assertSessionHasNoErrors();

    expect($collection->fresh()->products->pluck('id')->all())->toBe([$sitting->id, $joining->id])
        ->and($joining->fresh()->collections->first()->pivot->position)->toBe(4);
});

it('never lets a product be related to itself', function () {
    $product = Product::factory()->create();
    $other = Product::factory()->create();

    $this->put(route('admin.products.update', $product), productPayload([
        'number' => $product->number,
        'related' => [$product->id, $other->id],
    ]))->assertSessionHasNoErrors();

    expect($product->related->pluck('id')->all())->toBe([$other->id]);
});

it('does not offer the product itself as something to relate to', function () {
    $product = Product::factory()->create(['name' => 'The One Being Edited']);
    Product::factory()->create(['name' => 'Another Design']);

    $relatable = $this->get(route('admin.products.edit', $product))->viewData('relatable');

    expect($relatable->pluck('id')->all())->not->toContain($product->id);
});

it('deletes softly, so an order keeps its history', function () {
    $product = Product::factory()->create();

    $this->delete(route('admin.products.destroy', $product))
        ->assertRedirect(route('admin.products.index'));

    expect(Product::query()->count())->toBe(0);
    expect(Product::withTrashed()->count())->toBe(1);
});

it('rebuilds the form with what was typed when validation fails', function () {
    $this->from(route('admin.products.create'))
        ->post(route('admin.products.store'), productPayload([
            'name' => '',
            'threads' => 'Blue, silver, copper-rose',
        ]))
        ->assertRedirect(route('admin.products.create'))
        ->assertSessionHasErrors('name');

    $this->followingRedirects()
        ->from(route('admin.products.create'))
        ->post(route('admin.products.store'), productPayload(['name' => '']))
        ->assertSee('Blue, silver, copper-rose');
});

/*
 * A new record's fields are null, and `null.trim()` throws: seeded that way,
 * the live heading died on its first evaluation and the preview never ran.
 */
it('seeds the live heading with strings on a blank product', function () {
    $content = $this->get(route('admin.products.create'))->assertOk()->getContent();

    expect($content)
        ->toContain("lead: ''")
        ->toContain("tail: ''")
        ->toContain("name: ''")
        ->not->toContain('name: null');
});
