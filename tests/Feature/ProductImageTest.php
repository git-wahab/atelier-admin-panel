<?php

use App\Enums\ImageRole;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->create());
    $this->product = Product::factory()->create(['slug' => 'whispering-crane-bird']);
});

/**
 * A stored image's row, with everything the request requires of it.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function imageRow(ProductImage $image, array $overrides = []): array
{
    return array_merge([
        'alt' => $image->alt,
        'position' => $image->position,
        'remove' => '0',
    ], $overrides);
}

it('groups a product&rsquo;s images by role', function () {
    ProductImage::factory()->for($this->product)->hoodie()->create(['alt' => 'The front of it']);
    ProductImage::factory()->for($this->product)->gallery()->create(['alt' => 'A sleeve detail']);

    $this->get(route('admin.products.edit', $this->product))
        ->assertOk()
        ->assertSee('Hoodie')
        ->assertSee('Gallery')
        ->assertDontSee('Figures')
        ->assertSee('The front of it')
        ->assertSee('A sleeve detail');
});

it('reads an uploaded image&rsquo;s dimensions from the file rather than a field', function () {
    $this->put(route('admin.products.images', $this->product), [
        'uploads' => [
            'gallery' => [
                'file' => UploadedFile::fake()->image('strip.jpg', 843, 1264),
                'alt' => 'The hoodie laid flat',
            ],
        ],
    ])->assertRedirect();

    $image = $this->product->images()->sole();

    expect($image)
        ->role->toBe(ImageRole::Gallery)
        ->alt->toBe('The hoodie laid flat')
        ->width->toBe(843)
        ->height->toBe(1264)
        ->position->toBe(1);

    Storage::disk('public')->assertExists($image->path);
    expect($image->path)->toStartWith('products/whispering-crane-bird/');
});

/*
 * A product carries exactly one of each singular role, so a second upload is a
 * replacement. Saying so beats refusing: replacing is what the person came for.
 */
it('replaces the hoodie image rather than keeping two', function () {
    $old = ProductImage::factory()->for($this->product)->hoodie()->create([
        'path' => 'products/whispering-crane-bird/old.jpg',
    ]);
    Storage::disk('public')->put($old->path, 'old bytes');

    $this->put(route('admin.products.images', $this->product), [
        'uploads' => [
            'hoodie' => [
                'file' => UploadedFile::fake()->image('front.jpg', 900, 1200),
                'alt' => 'The new front shot',
            ],
        ],
    ])->assertRedirect();

    expect($this->product->images()->where('role', ImageRole::Hoodie)->count())->toBe(1);
    expect(ProductImage::query()->whereKey($old->id)->exists())->toBeFalse();
    Storage::disk('public')->assertMissing($old->path);
});

it('refuses a file with no description, saying why it cannot wait', function () {
    $this->put(route('admin.products.images', $this->product), [
        'uploads' => [
            'gallery' => ['file' => UploadedFile::fake()->image('strip.jpg')],
        ],
    ])->assertSessionHasErrors('uploads.gallery.alt');

    expect(session('errors')->first('uploads.gallery.alt'))->toContain('read out in place of the picture');
    expect($this->product->images()->count())->toBe(0);
});

it('refuses a file that is not an image', function () {
    $this->put(route('admin.products.images', $this->product), [
        'uploads' => [
            'gallery' => [
                'file' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
                'alt' => 'Not a picture',
            ],
        ],
    ])->assertSessionHasErrors('uploads.gallery.file');
});

it('removes a ticked image and its file', function () {
    $image = ProductImage::factory()->for($this->product)->gallery()->create([
        'path' => 'products/whispering-crane-bird/going.jpg',
    ]);
    Storage::disk('public')->put($image->path, 'bytes');

    $this->put(route('admin.products.images', $this->product), [
        'images' => [$image->id => imageRow($image, ['remove' => '1'])],
    ])->assertRedirect();

    expect(ProductImage::query()->whereKey($image->id)->exists())->toBeFalse();
    Storage::disk('public')->assertMissing($image->path);
});

it('saves the order the rows were dragged into', function () {
    $first = ProductImage::factory()->for($this->product)->gallery()->create(['position' => 0]);
    $second = ProductImage::factory()->for($this->product)->gallery()->create(['position' => 1]);

    $this->put(route('admin.products.images', $this->product), [
        'images' => [
            $first->id => imageRow($first, ['position' => 1]),
            $second->id => imageRow($second, ['position' => 0]),
        ],
    ])->assertRedirect();

    expect($this->product->images()->orderBy('position')->pluck('id')->all())
        ->toBe([$second->id, $first->id]);
});

it('ignores a row keyed to another product&rsquo;s image', function () {
    $other = ProductImage::factory()->for(Product::factory())->gallery()->create(['alt' => 'Not ours']);

    $this->put(route('admin.products.images', $this->product), [
        'images' => [$other->id => ['alt' => 'Rewritten', 'position' => 0, 'remove' => '1']],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($other->fresh())->not->toBeNull()->and($other->fresh()->alt)->toBe('Not ours');
});

/*
 * Figures were removed. A form or script still sending one must not bring the
 * role back in through the upload slots.
 */
it('ignores an upload sent under the old figure role', function () {
    $this->put(route('admin.products.images', $this->product), [
        'uploads' => [
            'figure' => [
                'file' => UploadedFile::fake()->image('plate.jpg', 600, 800),
                'alt' => 'A plate',
            ],
        ],
    ])->assertRedirect();

    expect($this->product->images()->count())->toBe(0);
});
