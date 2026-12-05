<?php

use App\Enums\SettingCast;
use App\Models\Collection;
use App\Models\Faq;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;

use function Pest\Laravel\getJson;

/**
 * The read half of the public API: what the storefront renders a page from.
 *
 * Most of these assert on what is *absent* as much as what is present. The
 * whole reason the catalogue has two fixed shapes is that the card one stays
 * small, and a card that quietly grows a `description` field is a regression
 * nobody notices until a cold render ships a megabyte.
 */
it('lists published products in the card shape', function () {
    Product::factory()->withStandardSizes()->withRequiredImages()->create([
        'slug' => 'whispering-crane-bird',
        'name' => 'Whispering Crane Bird',
        'price_minor' => 12000,
    ]);

    $response = getJson('/api/v1/products')->assertOk();

    $card = $response->json('data.0');

    expect($card)->toHaveKeys([
        'slug', 'name', 'nameLead', 'nameTail', 'number', 'short', 'price',
        'currency',
        'isFeatured', 'inStock', 'hoodie',
    ]);

    expect($card['slug'])->toBe('whispering-crane-bird')
        ->and($card['price'])->toBe(12000)
        ->and($card['inStock'])->toBeTrue()
        ->and($card['hoodie'])->toHaveKeys(['src', 'alt', 'width', 'height']);
});

it('keeps the long copy out of the card shape', function () {
    Product::factory()->withStandardSizes()->create();

    $card = getJson('/api/v1/products')->assertOk()->json('data.0');

    expect($card)->not->toHaveKeys([
        'description', 'pair', 'gallery', 'variants', 'related',
    ]);
});

it('hides products that are inactive, unpublished or scheduled', function () {
    Product::factory()->create(['slug' => 'on-sale']);
    Product::factory()->inactive()->create(['slug' => 'switched-off']);
    Product::factory()->unpublished()->create(['slug' => 'never-published']);
    Product::factory()->scheduled()->create(['slug' => 'next-week']);

    $slugs = getJson('/api/v1/products')->assertOk()->collect('data')->pluck('slug');

    expect($slugs->all())->toBe(['on-sale']);
});

it('rolls inStock up from the variants so a card can be marked sold out', function () {
    $product = Product::factory()->create();
    ProductVariant::factory()->for($product)->outOfStock()->size('M')->create();

    expect(getJson('/api/v1/products')->json('data.0.inStock'))->toBeFalse();
});

it('caps per_page so one request cannot ask for the whole catalogue', function () {
    Product::factory()->count(3)->create();

    $meta = getJson('/api/v1/products?per_page=5000')->assertOk()->json('meta');

    expect($meta['perPage'])->toBe(60);
});

it('paginates with the storefronts own meta shape', function () {
    Product::factory()->count(30)->create();

    $body = getJson('/api/v1/products')->assertOk()->json();

    expect($body['meta'])->toBe([
        'page' => 1,
        'perPage' => 24,
        'total' => 30,
        'lastPage' => 2,
    ]);

    expect($body['links']['next'])->toContain('page=2');
    expect($body['data'])->toHaveCount(24);
});

it('filters by collection, featured and search term', function () {
    $winter = Collection::factory()->create(['slug' => 'winter-capsule']);

    $inside = Product::factory()->featured()->create(['name' => 'Whispering Crane Bird']);
    $outside = Product::factory()->create(['name' => 'Peony Garden']);

    $winter->products()->attach($inside, ['position' => 0]);

    expect(getJson('/api/v1/products?collection=winter-capsule')->collect('data')->pluck('slug')->all())
        ->toBe([$inside->slug]);

    expect(getJson('/api/v1/products?featured=1')->collect('data')->pluck('slug')->all())
        ->toBe([$inside->slug]);

    expect(getJson('/api/v1/products?q=Peony')->collect('data')->pluck('slug')->all())
        ->toBe([$outside->slug]);
});

it('sorts by price in both directions and falls back to position for an unknown sort', function () {
    Product::factory()->create(['slug' => 'dear', 'price_minor' => 20000, 'position' => 1]);
    Product::factory()->create(['slug' => 'cheap', 'price_minor' => 9000, 'position' => 0]);

    expect(getJson('/api/v1/products?sort=price_asc')->collect('data')->pluck('slug')->all())
        ->toBe(['cheap', 'dear']);

    expect(getJson('/api/v1/products?sort=price_desc')->collect('data')->pluck('slug')->all())
        ->toBe(['dear', 'cheap']);

    /* An unrecognised sort is not an error and is not passed to the database. */
    expect(getJson('/api/v1/products?sort=price_minor;drop')->collect('data')->pluck('slug')->all())
        ->toBe(['cheap', 'dear']);
});

it('returns the full shape for one product, with related and collections resolved', function () {
    $related = Product::factory()->withRequiredImages()->create(['slug' => 'midnight-bloom']);
    $collection = Collection::factory()->create(['slug' => 'winter-capsule', 'name' => 'Winter Capsule']);

    $product = Product::factory()->withStandardSizes()->withRequiredImages()->create([
        'slug' => 'whispering-crane-bird',
    ]);
    $product->addRelated($related);
    $collection->products()->attach($product, ['position' => 0]);

    $data = getJson('/api/v1/products/whispering-crane-bird')->assertOk()->json('data');

    expect($data['description'])->not->toBeNull()
        ->and($data['pair'])->toBeString()
        ->and($data['sizes'])->toBe(['XS', 'S', 'M', 'L', 'XL'])
        ->and($data['variants'][0])->toHaveKeys(['size', 'inStock', 'price'])
        ->and($data['collections'])->toBe([['slug' => 'winter-capsule', 'name' => 'Winter Capsule']])
        ->and($data['related'][0]['slug'])->toBe('midnight-bloom')
        ->and($data)->not->toHaveKey('figures');

    /* Related entries are cards, so the detail payload does not nest itself. */
    expect($data['related'][0])->not->toHaveKey('description');

    /* The motif, the artwork and closing headings, and the materials were removed. */
    expect($data)->not->toHaveKeys([
        'motif', 'motifNote', 'story', 'artHeading', 'closeHeading',
        'fleece', 'dot', 'threads',
    ]);
});

it('never sends a stock count to the storefront', function () {
    $product = Product::factory()->create(['slug' => 'crane']);
    ProductVariant::factory()->for($product)->size('M')->create(['stock' => 7]);

    $data = getJson('/api/v1/products/crane')->assertOk()->json('data');

    expect($data['variants'][0])->toBe(['size' => 'M', 'inStock' => true, 'price' => $product->price_minor]);
});

it('leaves a discontinued size out of the picker and keeps a sold-out one in it', function () {
    $product = Product::factory()->create(['slug' => 'crane']);
    ProductVariant::factory()->for($product)->size('S', 0)->outOfStock()->create();
    ProductVariant::factory()->for($product)->size('M', 1)->inactive()->create();

    $data = getJson('/api/v1/products/crane')->assertOk()->json('data');

    expect($data['sizes'])->toBe(['S'])
        ->and($data['variants'][0]['inStock'])->toBeFalse();
});

it('answers 404 the same way for unknown, inactive and unpublished slugs', function () {
    Product::factory()->inactive()->create(['slug' => 'switched-off']);
    Product::factory()->unpublished()->create(['slug' => 'never-published']);

    getJson('/api/v1/products/no-such-thing')->assertNotFound();
    getJson('/api/v1/products/switched-off')->assertNotFound();
    getJson('/api/v1/products/never-published')->assertNotFound();
});

it('lists collections with a count of their published members only', function () {
    $collection = Collection::factory()->create(['slug' => 'winter-capsule']);
    $collection->products()->attach(Product::factory()->create(), ['position' => 0]);
    $collection->products()->attach(Product::factory()->unpublished()->create(), ['position' => 1]);

    Collection::factory()->unpublished()->create(['slug' => 'hidden']);

    $data = getJson('/api/v1/collections')->assertOk()->json('data');

    expect($data)->toHaveCount(1)
        ->and($data[0]['slug'])->toBe('winter-capsule')
        ->and($data[0]['productCount'])->toBe(1)
        ->and($data[0])->not->toHaveKey('products');
});

it('returns a collection with its members in pivot order, paginated', function () {
    $collection = Collection::factory()->create(['slug' => 'winter-capsule']);
    $second = Product::factory()->create(['slug' => 'second']);
    $first = Product::factory()->create(['slug' => 'first']);

    $collection->products()->attach($first, ['position' => 0]);
    $collection->products()->attach($second, ['position' => 1]);

    $body = getJson('/api/v1/collections/winter-capsule')->assertOk()->json();

    expect($body['data']['description'])->not->toBeNull()
        ->and(array_column($body['data']['products'], 'slug'))->toBe(['first', 'second'])
        ->and($body['meta']['total'])->toBe(2);
});

it('answers 404 for a collection that is not published', function () {
    Collection::factory()->unpublished()->create(['slug' => 'hidden']);

    getJson('/api/v1/collections/hidden')->assertNotFound();
    getJson('/api/v1/collections/no-such-thing')->assertNotFound();
});

it('returns active FAQ entries in the editors order', function () {
    Faq::factory()->create(['question' => 'Second', 'position' => 1]);
    Faq::factory()->create(['question' => 'First', 'position' => 0]);
    Faq::factory()->create(['question' => 'Hidden', 'position' => 2, 'is_active' => false]);

    $data = getJson('/api/v1/faqs')->assertOk()->json('data');

    expect(array_column($data, 'question'))->toBe(['First', 'Second']);
});

it('serialises only the public settings groups', function () {
    Setting::put('brand_name', 'Atelier', group: 'commerce');

    $data = getJson('/api/v1/settings')->assertOk()->json('data');

    expect($data)->toHaveKeys(['brandName', 'currency', 'currencySymbol', 'shippingFlat', 'taxRateBp', 'sizes', 'notes', 'contact'])
        ->and($data['brandName'])->toBe('Atelier');

    /* How the shop is run, not what the shop sells. */
    expect($data)->not->toHaveKeys(['lowStockThreshold', 'featuredLimit', 'paymentInstructions']);
});

it('builds the global sizes union from variants actually on sale, in picker order', function () {
    Setting::put('default_sizes', ['XS', 'S', 'M', 'L', 'XL'], SettingCast::Json, 'commerce');

    $product = Product::factory()->create();
    ProductVariant::factory()->for($product)->size('L')->create();
    ProductVariant::factory()->for($product)->size('XS')->create();
    ProductVariant::factory()->for($product)->size('M')->inactive()->create();

    $hidden = Product::factory()->unpublished()->create();
    ProductVariant::factory()->for($hidden)->size('XL')->create();

    expect(getJson('/api/v1/settings')->json('data.sizes'))->toBe(['XS', 'L']);
});
