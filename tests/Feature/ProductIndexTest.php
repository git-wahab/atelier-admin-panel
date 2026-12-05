<?php

use App\Models\Collection;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('keeps a guest out of the catalogue', function () {
    auth()->logout();

    $this->get(route('admin.products.index'))->assertRedirect('/login');
});

it('lists the catalogue', function () {
    $product = Product::factory()->create(['name' => 'Whispering Crane Bird', 'number' => '01']);

    $this->get(route('admin.products.index'))
        ->assertOk()
        ->assertSee('Whispering Crane Bird')
        ->assertSee($product->slug);
});

it('paginates at fifty, not the panel default of twenty-five', function () {
    Product::factory()->count(51)->create();

    $response = $this->get(route('admin.products.index'))->assertOk();

    expect($response->viewData('products')->perPage())->toBe(50);
    expect($response->viewData('products')->count())->toBe(50);
});

it('searches name, slug, number and threads', function () {
    /*
     * Both rows are spelled out rather than left to the factory: its slug ends
     * in a random number, which can contain the digits another row is searched
     * for and make this fail now and then.
     */
    $crane = Product::factory()->create([
        'name' => 'Whispering Crane Bird',
        'slug' => 'whispering-crane-bird',
        'number' => '01',
        'threads' => 'Blue, silver',
    ]);
    $fox = Product::factory()->create([
        'name' => 'Quiet Fox',
        'slug' => 'quiet-fox',
        'number' => '02',
        'threads' => 'Rust, amber',
    ]);

    $byName = $this->get(route('admin.products.index', ['q' => 'Crane']))->viewData('products');
    expect($byName->pluck('id')->all())->toBe([$crane->id]);

    $byNumber = $this->get(route('admin.products.index', ['q' => '02']))->viewData('products');
    expect($byNumber->pluck('id')->all())->toBe([$fox->id]);

    $byThreads = $this->get(route('admin.products.index', ['q' => 'amber']))->viewData('products');
    expect($byThreads->pluck('id')->all())->toBe([$fox->id]);

    $bySlug = $this->get(route('admin.products.index', ['q' => $crane->slug]))->viewData('products');
    expect($bySlug->pluck('id')->all())->toBe([$crane->id]);
});

it('filters by status, featured, collection and stock', function () {
    $collection = Collection::factory()->create();

    $active = Product::factory()->featured()->create(['is_active' => true]);
    $inactive = Product::factory()->create(['is_active' => false, 'is_featured' => false]);

    $active->collections()->attach($collection, ['position' => 0]);
    ProductVariant::factory()->for($active)->create(['size' => 'S', 'stock' => 4]);
    ProductVariant::factory()->for($inactive)->create(['size' => 'S', 'stock' => 0]);

    $ids = fn (array $query) => $this->get(route('admin.products.index', $query))
        ->viewData('products')->pluck('id')->all();

    expect($ids(['status' => 'active']))->toBe([$active->id]);
    expect($ids(['status' => 'inactive']))->toBe([$inactive->id]);
    expect($ids(['featured' => 'yes']))->toBe([$active->id]);
    expect($ids(['featured' => 'no']))->toBe([$inactive->id]);
    expect($ids(['collection' => $collection->id]))->toBe([$active->id]);
    expect($ids(['stock' => 'in']))->toBe([$active->id]);
    expect($ids(['stock' => 'out']))->toBe([$inactive->id]);
});

it('keeps every filter in the query string so the view is a sendable URL', function () {
    Product::factory()->count(60)->create(['is_active' => true]);

    $response = $this->get(route('admin.products.index', ['status' => 'active', 'q' => '']))->assertOk();

    $nextPage = $response->viewData('products')->nextPageUrl();

    expect($nextPage)->toContain('status=active');
    expect($nextPage)->toContain('page=2');

    // per_page is deliberately absent: one cache shape per page, not one per
    // visitor's preference.
    expect($nextPage)->not->toContain('per_page');
});

it('totals stock across a product\'s variants', function () {
    $product = Product::factory()->create();
    // (product_id, size) is unique, so the sizes are named rather than left to
    // chance — two random picks collide often enough to fail at random.
    ProductVariant::factory()->for($product)->create(['size' => 'S', 'stock' => 3]);
    ProductVariant::factory()->for($product)->create(['size' => 'M', 'stock' => 4]);

    $row = $this->get(route('admin.products.index'))->viewData('products')->first();

    expect((int) $row->total_stock)->toBe(7);
});

/*
 * A column name arriving from the query string is untrusted input. Passing it
 * to orderBy unchecked turns the index into a way to probe the schema.
 */
it('ignores a sort column it does not recognise', function () {
    Product::factory()->count(2)->create();

    $response = $this->get(route('admin.products.index', ['sort' => 'password']))->assertOk();

    expect($response->viewData('sort'))->toBe('position');
});

it('sorts by a column it does recognise', function () {
    $first = Product::factory()->create(['name' => 'Alpha', 'position' => 9]);
    $second = Product::factory()->create(['name' => 'Beta', 'position' => 1]);

    $byName = $this->get(route('admin.products.index', ['sort' => 'name']))
        ->viewData('products')->pluck('id')->all();
    expect($byName)->toBe([$first->id, $second->id]);

    $byPosition = $this->get(route('admin.products.index'))
        ->viewData('products')->pluck('id')->all();
    expect($byPosition)->toBe([$second->id, $first->id]);
});

/*
 * Dragging the third row of a filtered list has no defined meaning, so the
 * handle is withheld rather than left to do something arbitrary.
 */
it('offers dragging only on an unfiltered list in position order', function () {
    Product::factory()->count(2)->create();

    expect($this->get(route('admin.products.index'))->viewData('reorderable'))->toBeTrue();

    expect($this->get(route('admin.products.index', ['q' => 'x']))->viewData('reorderable'))->toBeFalse();
    expect($this->get(route('admin.products.index', ['sort' => 'name']))->viewData('reorderable'))->toBeFalse();
    expect($this->get(route('admin.products.index', ['direction' => 'desc']))->viewData('reorderable'))->toBeFalse();
    expect($this->get(route('admin.products.index', ['status' => 'active']))->viewData('reorderable'))->toBeFalse();
});

it('says so when nothing matches, differently from an empty catalogue', function () {
    $this->get(route('admin.products.index'))
        ->assertOk()
        ->assertSee('No products yet.');

    Product::factory()->create(['name' => 'Whispering Crane Bird']);

    $this->get(route('admin.products.index', ['q' => 'nothing-matches-this']))
        ->assertOk()
        ->assertSee('No product matches these filters.');
});

it('reports how much of the homepage is spoken for', function () {
    Setting::put('featured_limit', 3);
    Product::factory()->featured()->count(2)->create();

    $this->get(route('admin.products.index'))
        ->assertOk()
        ->assertSee('2 of 3 featured on the homepage');
});
