<?php

use App\Models\Collection;
use App\Models\Product;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

/**
 * One valid submission, with only what a test changes spelled out.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function collectionFields(array $overrides = []): array
{
    return array_merge([
        'slug' => 'winter-flight',
        'name' => 'Winter Flight',
        'name_lead' => 'Winter',
        'name_tail' => 'Flight',
        'short' => 'Six designs drawn in the cold months.',
        'description' => 'A longer paragraph beneath the heading.',
        'position' => 0,
        'is_active' => '1',
    ], $overrides);
}

it('keeps a guest out of the form', function () {
    auth()->logout();

    $this->get(route('admin.collections.create'))->assertRedirect('/login');
});

it('creates a collection and sends you on to its products', function () {
    $this->post(route('admin.collections.store'), collectionFields())
        ->assertRedirect(route('admin.collections.edit', Collection::query()->sole()))
        ->assertSessionHas('status', 'Collection “Winter Flight” created. Add its products below.');

    $collection = Collection::query()->sole();

    expect($collection->slug)->toBe('winter-flight')
        ->and($collection->is_active)->toBeTrue()
        ->and($collection->headingMatchesName())->toBeTrue();
});

it('requires the lead and tail to read as the full name', function () {
    $this->post(route('admin.collections.store'), collectionFields([
        'name' => 'Winter Flight',
        'name_lead' => 'Winter',
        'name_tail' => 'Migration',
    ]))->assertSessionHasErrors('name_lead');

    expect(Collection::query()->count())->toBe(0);
});

it('refuses a slug that is not one', function () {
    $this->post(route('admin.collections.store'), collectionFields(['slug' => 'Winter Flight!']))
        ->assertSessionHasErrors([
            'slug' => 'The slug may contain only lowercase letters, numbers and single hyphens.',
        ]);
});

it('refuses a slug another collection already holds, and allows its own', function () {
    Collection::factory()->create(['slug' => 'winter-flight']);
    $other = Collection::factory()->create(['slug' => 'summer-hush']);

    $this->post(route('admin.collections.store'), collectionFields(['slug' => 'winter-flight']))
        ->assertSessionHasErrors('slug');

    $this->put(route('admin.collections.update', $other), collectionFields([
        'slug' => 'summer-hush',
        'unlock_slug' => '1',
    ]))->assertSessionHasNoErrors();
});

/*
 * The live URL and every link to it break, so the lock is deliberate: a save
 * that does not tick the box leaves the slug where it was, whatever the field
 * was carrying.
 */
it('leaves the slug alone on a save that did not unlock it', function () {
    $collection = Collection::factory()->create(['slug' => 'winter-flight']);

    $this->put(route('admin.collections.update', $collection), collectionFields([
        'slug' => 'something-else',
    ]))->assertSessionHasNoErrors();

    expect($collection->fresh()->slug)->toBe('winter-flight');
});

it('changes the slug once the box is ticked', function () {
    $collection = Collection::factory()->create(['slug' => 'winter-flight']);

    $this->put(route('admin.collections.update', $collection), collectionFields([
        'slug' => 'winter-migration',
        'unlock_slug' => '1',
    ]))->assertSessionHas('status', 'Saved.');

    expect($collection->fresh()->slug)->toBe('winter-migration');
});

it('still checks the slug it is asked to change', function () {
    $collection = Collection::factory()->create(['slug' => 'winter-flight']);

    $this->put(route('admin.collections.update', $collection), collectionFields([
        'slug' => 'Not A Slug',
        'unlock_slug' => '1',
    ]))->assertSessionHasErrors('slug');

    expect($collection->fresh()->slug)->toBe('winter-flight');
});

it('renders the slug locked on an existing collection and open on a new one', function () {
    $collection = Collection::factory()->create();

    $this->get(route('admin.collections.edit', $collection))
        ->assertOk()
        ->assertSee('Let me change the slug')
        ->assertSee('x-bind:readonly="! unlockSlug"', escape: false);

    $this->get(route('admin.collections.create'))
        ->assertOk()
        ->assertDontSee('Let me change the slug')
        ->assertSee('Locked once saved.');
});

it('deletes a collection without touching its products', function () {
    $collection = Collection::factory()->create(['name' => 'Winter Flight']);
    $product = Product::factory()->create();
    $collection->products()->attach($product, ['position' => 0]);

    $this->delete(route('admin.collections.destroy', $collection))
        ->assertRedirect(route('admin.collections.index'))
        ->assertSessionHas('status', 'Collection “Winter Flight” deleted. Its products are untouched.');

    expect($collection->fresh()->trashed())->toBeTrue()
        ->and($product->fresh())->not->toBeNull();

    // The membership rows stay with it, so a restore brings the running order
    // back rather than an empty shell.
    $this->assertDatabaseHas('collection_product', [
        'collection_id' => $collection->getKey(),
        'product_id' => $product->getKey(),
    ]);
});

it('says what a delete will do before it does it', function () {
    $collection = Collection::factory()->create(['name' => 'Winter Flight']);

    $this->get(route('admin.collections.edit', $collection))
        ->assertOk()
        ->assertSee('Delete “Winter Flight”?', escape: false)
        ->assertSee('Its products are untouched', escape: false);
});

/*
 * A new record's fields are null, and `null.trim()` throws: seeded that way,
 * the live heading died on its first evaluation and the preview never ran.
 */
it('seeds the live heading with strings on a blank collection', function () {
    $content = $this->get(route('admin.collections.create'))->assertOk()->getContent();

    expect($content)
        ->toContain("lead: ''")
        ->toContain("tail: ''")
        ->toContain("name: ''")
        ->not->toContain('name: null');
});
