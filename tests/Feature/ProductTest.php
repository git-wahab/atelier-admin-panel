<?php

use App\Models\Collection;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\QueryException;

it('hides an inactive product from the public scope', function () {
    Product::factory()->create();
    Product::factory()->inactive()->create();

    expect(Product::published()->count())->toBe(1);
});

it('treats a null published_at as never published', function () {
    Product::factory()->unpublished()->create();

    expect(Product::published()->count())->toBe(0)
        ->and(Product::count())->toBe(1);
});

it('hides a product published in the future', function () {
    Product::factory()->scheduled()->create();

    expect(Product::published()->count())->toBe(0);
});

it('rolls stock up across variants for the card payload', function () {
    $product = Product::factory()->create();
    ProductVariant::factory()->for($product)->outOfStock()->create(['size' => 'S']);
    ProductVariant::factory()->for($product)->create(['size' => 'M', 'stock' => 3]);

    expect($product->load('activeVariants')->isInStock())->toBeTrue()
        ->and($product->load('variants')->totalStock())->toBe(3);
});

it('is sold out when every active variant is sold out', function () {
    $product = Product::factory()->create();
    ProductVariant::factory()->for($product)->outOfStock()->create(['size' => 'S']);
    ProductVariant::factory()->for($product)->outOfStock()->create(['size' => 'M']);

    expect($product->load('activeVariants')->isInStock())->toBeFalse();
});

it('ignores a discontinued size when rolling stock up', function () {
    $product = Product::factory()->create();
    ProductVariant::factory()->for($product)->inactive()->create(['size' => 'S', 'stock' => 99]);
    ProductVariant::factory()->for($product)->outOfStock()->create(['size' => 'M']);

    expect($product->load('activeVariants')->isInStock())->toBeFalse();
});

it('resolves a variant price override over the product price', function () {
    $product = Product::factory()->create(['price_minor' => 12000]);
    $inherits = ProductVariant::factory()->for($product)->create(['size' => 'M', 'price_minor' => null]);
    $overrides = ProductVariant::factory()->for($product)->create(['size' => 'L', 'price_minor' => 13000]);

    expect($inherits->resolvedPriceMinor())->toBe(12000)
        ->and($overrides->resolvedPriceMinor())->toBe(13000);
});

it('refuses to relate a product to itself', function () {
    $product = Product::factory()->create();

    expect(fn () => $product->addRelated($product))->toThrow(InvalidArgumentException::class);

    expect($product->related()->count())->toBe(0);
});

it('keeps related products one-way', function () {
    $crane = Product::factory()->create();
    $bloom = Product::factory()->create();

    $crane->addRelated($bloom);

    expect($crane->related->pluck('id')->all())->toBe([$bloom->getKey()])
        ->and($bloom->related()->count())->toBe(0)
        ->and($bloom->relatedTo->pluck('id')->all())->toBe([$crane->getKey()]);
});

it('orders related products by their pivot position', function () {
    $product = Product::factory()->create();
    $first = Product::factory()->create();
    $second = Product::factory()->create();

    $product->addRelated($second, position: 1);
    $product->addRelated($first, position: 0);

    expect($product->load('related')->related->pluck('id')->all())
        ->toBe([$first->getKey(), $second->getKey()]);
});

it('refuses two products with the same slug', function () {
    Product::factory()->create(['slug' => 'whispering-crane-bird']);

    expect(fn () => Product::factory()->create(['slug' => 'whispering-crane-bird']))
        ->toThrow(QueryException::class);
});

it('refuses two variants of the same size on one product', function () {
    $product = Product::factory()->create();
    ProductVariant::factory()->for($product)->create(['size' => 'M']);

    expect(fn () => ProductVariant::factory()->for($product)->create(['size' => 'M']))
        ->toThrow(QueryException::class);
});

it('searches name, number and threads', function () {
    Product::factory()->create(['name' => 'Whispering Crane Bird', 'threads' => 'Blue, silver, copper-rose']);
    Product::factory()->create(['name' => 'Midnight Bloom', 'threads' => 'Violet, lilac, sage green']);

    expect(Product::search('crane')->count())->toBe(1)
        ->and(Product::search('lilac')->count())->toBe(1)
        ->and(Product::search('nothing here')->count())->toBe(0);
});

it('soft-deletes a product rather than losing its order history', function () {
    $product = Product::factory()->create();

    $product->delete();

    expect(Product::count())->toBe(0)
        ->and(Product::withTrashed()->count())->toBe(1);
});

it('orders collection members by the pivot position, not the product position', function () {
    $collection = Collection::factory()->create();
    $first = Product::factory()->create(['position' => 9]);
    $second = Product::factory()->create(['position' => 0]);

    $collection->products()->attach([
        $first->getKey() => ['position' => 0],
        $second->getKey() => ['position' => 1],
    ]);

    expect($collection->load('products')->products->pluck('id')->all())
        ->toBe([$first->getKey(), $second->getKey()]);
});
