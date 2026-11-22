<?php

use App\Enums\ImageRatio;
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
    ProductImage::factory()->for($this->product)->figure()->create(['alt' => 'A sleeve detail']);

    $this->get(route('admin.products.edit', $this->product))
        ->assertOk()
        ->assertSee('Hoodie')
        ->assertSee('Figures')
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

it('saves a figure&rsquo;s caption, note, ratio, focal point and ground', function () {
    $figure = ProductImage::factory()->for($this->product)->figure()->create();

    $this->put(route('admin.products.images', $this->product), [
        'images' => [
            $figure->id => imageRow($figure, [
                'alt' => 'The crane in flight',
                'caption' => '2 · the crane',
                'note' => 'Stitched in copper-rose.',
                'ratio' => '4/5',
                'focal_position' => '50% 0%',
                'is_plain' => '1',
                'position' => 3,
            ]),
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($figure->fresh())
        ->alt->toBe('The crane in flight')
        ->caption->toBe('2 · the crane')
        ->note->toBe('Stitched in copper-rose.')
        ->ratio->toBe(ImageRatio::FourByFive)
        ->focal_position->toBe('50% 0%')
        ->is_plain->toBeTrue()
        ->position->toBe(3);
});

it('needs both a caption and a note on a figure', function () {
    $figure = ProductImage::factory()->for($this->product)->figure()->create();

    $this->put(route('admin.products.images', $this->product), [
        'images' => [$figure->id => imageRow($figure, ['caption' => '', 'note' => ''])],
    ])
        ->assertSessionHasErrors("images.{$figure->id}.caption")
        ->assertSessionHasErrors("images.{$figure->id}.note");
});

it('needs a caption and a note on a figure being added', function () {
    $this->put(route('admin.products.images', $this->product), [
        'uploads' => [
            'figure' => [
                'file' => UploadedFile::fake()->image('plate.jpg'),
                'alt' => 'A sleeve',
                'caption' => '',
                'note' => '',
            ],
        ],
    ])->assertSessionHasErrors(['uploads.figure.caption', 'uploads.figure.note']);

    expect($this->product->images()->count())->toBe(0);
});

/*
 * The columns exist on every row, but only a figure's are read. The stored role
 * decides which a row may write, not which fields a request carried.
 */
it('will not write a caption onto a gallery image', function () {
    $gallery = ProductImage::factory()->for($this->product)->gallery()->create();

    $this->put(route('admin.products.images', $this->product), [
        'images' => [
            $gallery->id => imageRow($gallery, ['caption' => 'Smuggled in', 'is_plain' => '1']),
        ],
    ])->assertRedirect();

    expect($gallery->fresh())->caption->toBeNull()->is_plain->toBeFalse();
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

it('refuses a focal point that is not one of the nine', function () {
    $figure = ProductImage::factory()->for($this->product)->figure()->create();

    $this->put(route('admin.products.images', $this->product), [
        'images' => [$figure->id => imageRow($figure, ['focal_position' => '50% 20%'])],
    ])->assertSessionHasErrors("images.{$figure->id}.focal_position");
});

it('offers the focal point as nine fixed places, never as a typed pair', function () {
    ProductImage::factory()->for($this->product)->figure()->create();

    $content = $this->get(route('admin.products.edit', $this->product))->getContent();

    expect($content)
        ->toContain('value="0% 0%"')
        ->toContain('value="50% 50%"')
        ->toContain('value="100% 100%"')
        ->toContain('Bottom right');

    // Nine places plus the one that clears it.
    expect(substr_count($content, 'focal_position]"'))->toBe(10);
});
