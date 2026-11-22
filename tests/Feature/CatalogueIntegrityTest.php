<?php

use App\Enums\ImageRole;
use App\Models\Faq;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Setting;
use Database\Seeders\FaqSeeder;
use Database\Seeders\ProductSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Storage;

/**
 * The data-integrity assertions that used to live in the storefront's
 * tests/products.test.ts and tests/config.test.ts. They have no meaning there
 * once the catalogue is in a database, and real meaning here.
 */
beforeEach(function () {
    $this->seed([SettingsSeeder::class, FaqSeeder::class, ProductSeeder::class]);
});

it('seeds both designs with their variants and images', function () {
    expect(Product::count())->toBe(2)
        ->and(Product::published()->count())->toBe(2);

    foreach (Product::with(['variants', 'images'])->get() as $product) {
        expect($product->variants)->toHaveCount(5)
            ->and($product->variants->pluck('size')->all())->toBe(['XS', 'S', 'M', 'L', 'XL'])
            ->and($product->galleryImages)->toHaveCount(5)
            ->and($product->figureImages)->toHaveCount(3);
    }
});

it('stores a file in the images disk for every product image path', function () {
    $missing = ProductImage::all()
        ->reject(fn (ProductImage $image) => Storage::disk('public')->exists($image->path))
        ->pluck('path');

    expect($missing)->toBeEmpty();
});

it('reads intrinsic dimensions for every image so next/image can reserve space', function () {
    ProductImage::all()->each(function (ProductImage $image) {
        expect($image->width)->toBeGreaterThan(0)
            ->and($image->height)->toBeGreaterThan(0);
    });
});

it('gives every product a unique slug and a unique number', function () {
    expect(Product::pluck('slug')->duplicates())->toBeEmpty()
        ->and(Product::pluck('number')->duplicates())->toBeEmpty();
});

it('zero-pads every design number to two digits', function () {
    Product::pluck('number')->each(
        fn (string $number) => expect($number)->toMatch('/^\d{2}$/')
    );
});

it('stores every thread swatch as a six-digit hex colour', function () {
    Product::pluck('dot_hex')->each(
        fn (string $hex) => expect($hex)->toMatch('/^#[0-9A-Fa-f]{6}$/')
    );
});

it('rebuilds the full name from its lead and tail', function () {
    Product::all()->each(
        fn (Product $product) => expect($product->headingMatchesName())->toBeTrue()
    );
});

it('prices every product, which the storefront used a price map to guarantee', function () {
    expect(Product::whereNull('price_minor')->count())->toBe(0);

    Product::pluck('price_minor')->each(
        fn (int $price) => expect($price)->toBeGreaterThan(0)
    );
});

it('gives every product exactly one hoodie image and one pair image', function () {
    foreach (Product::all() as $product) {
        foreach (ImageRole::singular() as $role) {
            expect($product->images()->role($role)->count())->toBe(1);
        }
    }
});

it('gives every figure a caption and a note', function () {
    $figures = ProductImage::query()->role(ImageRole::Figure)->get();

    expect($figures)->not->toBeEmpty();

    $figures->each(function (ProductImage $figure) {
        expect($figure->caption)->not->toBeEmpty()
            ->and($figure->note)->not->toBeEmpty();
    });
});

it('seeds the six FAQ entries in editorial order', function () {
    expect(Faq::active()->count())->toBe(6)
        ->and(Faq::active()->first()->question)->toBe('Where is the embroidery on the hoodie?');
});

it('seeds every settings key the public API serialises', function () {
    $keys = [
        'brand_name', 'currency', 'currency_symbol', 'shipping_flat_minor', 'tax_rate_bp',
        'note_shipping', 'note_returns', 'note_fabric', 'note_fit', 'note_care',
        'note_size_guide', 'note_delivery', 'note_delivery_methods',
        'contact_email', 'contact_instagram', 'contact_other_social',
        'contact_hours', 'contact_response_time', 'payment_instructions',
    ];

    foreach ($keys as $key) {
        expect(Setting::query()->whereKey($key)->exists())->toBeTrue("missing setting [{$key}]");
    }
});

it('casts numeric settings to integers rather than strings', function () {
    expect(Setting::value('shipping_flat_minor'))->toBeInt()
        ->and(Setting::value('tax_rate_bp'))->toBeInt()
        ->and(Setting::value('default_sizes'))->toBe(['XS', 'S', 'M', 'L', 'XL']);
});
