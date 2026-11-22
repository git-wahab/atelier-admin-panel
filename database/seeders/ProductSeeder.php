<?php

namespace Database\Seeders;

use App\Enums\ImageRatio;
use App\Enums\ImageRole;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * The two existing designs, transcribed from the storefront's lib/products.ts
 * field for field. A seeder rather than hand-entry through the admin forms:
 * it is the faster honest route, and re-running it is how a mapping mistake
 * gets found.
 *
 * Stock is seeded at a placeholder figure. Set it to whatever is actually on
 * the shelf before the panel goes live.
 */
class ProductSeeder extends Seeder
{
    private const PLACEHOLDER_STOCK = 10;

    private const SIZES = ['XS', 'S', 'M', 'L', 'XL'];

    public function run(): void
    {
        foreach ($this->designs() as $design) {
            $product = Product::query()->updateOrCreate(
                ['slug' => $design['product']['slug']],
                $design['product'],
            );

            $this->seedVariants($product);
            $this->seedImages($product, $design['images']);
        }

        $this->seedRelations();
    }

    /**
     * Five variants per product, priced from the product's own price_minor.
     * A null price_minor on the variant inherits it.
     */
    private function seedVariants(Product $product): void
    {
        foreach (self::SIZES as $position => $size) {
            $product->variants()->updateOrCreate(
                ['size' => $size],
                [
                    'position' => $position,
                    'price_minor' => null,
                    'is_active' => true,
                    'stock' => self::PLACEHOLDER_STOCK,
                ],
            );
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $images
     */
    private function seedImages(Product $product, array $images): void
    {
        foreach ($images as $image) {
            [$width, $height] = $this->dimensionsOf($image['path']);

            $product->images()->updateOrCreate(
                ['role' => $image['role'], 'path' => $image['path']],
                [...$image, 'width' => $width, 'height' => $height],
            );
        }
    }

    /**
     * Point each design at the other. With two products this reproduces what
     * otherProduct() did; with more it is an editorial choice.
     */
    private function seedRelations(): void
    {
        $crane = Product::query()->where('slug', 'whispering-crane-bird')->first();
        $bloom = Product::query()->where('slug', 'midnight-bloom')->first();

        if ($crane === null || $bloom === null) {
            return;
        }

        $crane->addRelated($bloom);
        $bloom->addRelated($crane);
    }

    /**
     * Intrinsic size read from the file, never typed: these values exist to let
     * next/image reserve layout space, and a wrong one causes visible shift.
     *
     * @return array{0: int|null, 1: int|null}
     */
    private function dimensionsOf(string $path): array
    {
        $absolute = Storage::disk('public')->path($path);

        if (! is_file($absolute)) {
            return [null, null];
        }

        $size = @getimagesize($absolute);

        return $size === false ? [null, null] : [$size[0], $size[1]];
    }

    /**
     * @return array<int, array{product: array<string, mixed>, images: array<int, array<string, mixed>>}>
     */
    private function designs(): array
    {
        return [
            [
                'product' => [
                    'slug' => 'whispering-crane-bird',
                    'name' => 'Whispering Crane Bird',
                    'name_lead' => 'Whispering Crane',
                    'name_tail' => 'Bird',
                    'number' => '01',
                    'fleece' => 'Ivory',
                    'dot_hex' => '#C98763',
                    'threads' => 'Blue, silver, copper-rose',
                    'price_minor' => 12000,
                    'short' => 'Two cranes in flight among cherry blossom, embroidered in blue, silver and copper-rose on ivory fleece.',
                    'description' => 'Two cranes in flight among cherry blossom, embroidered the full length of both sleeves on soft ivory fleece. The body stays plain, so the sleeves carry the whole design.',
                    'motif' => 'Cranes and blossom',
                    'motif_note' => 'Two cranes, facing each other across the body.',
                    'art_heading_lead' => 'Two cranes,',
                    'art_heading_tail' => 'mirrored.',
                    'story' => 'A pair of cranes lifts through branches of cherry blossom, drawn in fine lines and filled with blue, silver and copper-rose thread. One half runs down each sleeve.',
                    'close_heading_lead' => 'Every feather,',
                    'close_heading_tail' => 'in thread.',
                    'position' => 0,
                    'is_active' => true,
                    'is_featured' => true,
                    'published_at' => now(),
                ],
                'images' => [
                    [
                        'role' => ImageRole::Hoodie,
                        'path' => 'products/crane-hoodie.jpg',
                        'alt' => 'Whispering Crane Bird hoodie in ivory with embroidered sleeves',
                        'position' => 0,
                    ],
                    [
                        'role' => ImageRole::Pair,
                        'path' => 'products/crane-pair.webp',
                        'alt' => 'Artwork, both sleeves',
                        'position' => 0,
                    ],
                    ['role' => ImageRole::Gallery, 'path' => 'products/crane-hoodie.jpg', 'alt' => 'The hoodie, front', 'position' => 0],
                    ['role' => ImageRole::Gallery, 'path' => 'products/crane-sleeve-left.jpg', 'alt' => 'Left sleeve embroidery', 'position' => 1],
                    ['role' => ImageRole::Gallery, 'path' => 'products/crane-sleeve-right.jpg', 'alt' => 'Right sleeve embroidery', 'position' => 2],
                    ['role' => ImageRole::Gallery, 'path' => 'products/crane-detail.jpg', 'alt' => 'Blossom detail', 'position' => 3],
                    ['role' => ImageRole::Gallery, 'path' => 'products/crane-pair.webp', 'alt' => 'Artwork, both sleeves', 'position' => 4],
                    [
                        'role' => ImageRole::Figure,
                        'path' => 'products/crane-art-left.webp',
                        'alt' => 'Left sleeve artwork',
                        'caption' => '1 · The artwork',
                        'note' => 'One sleeve, drawn flat.',
                        'ratio' => ImageRatio::ThreeByFour,
                        'is_plain' => true,
                        'position' => 0,
                    ],
                    [
                        'role' => ImageRole::Figure,
                        'path' => 'products/crane-sleeve-left.jpg',
                        'alt' => 'Left sleeve stitched',
                        'caption' => '2 · On the sleeve',
                        'note' => 'The same scene in thread, from shoulder down.',
                        'ratio' => ImageRatio::ThreeByFour,
                        'position' => 1,
                    ],
                    [
                        'role' => ImageRole::Figure,
                        'path' => 'products/crane-detail.jpg',
                        'alt' => 'Blossom close-up',
                        'caption' => '3 · Up close',
                        'note' => 'Blossom lifted off the fleece by dense stitching.',
                        'ratio' => ImageRatio::OneByOne,
                        'focal_position' => '50% 50%',
                        'position' => 2,
                    ],
                ],
            ],
            [
                'product' => [
                    'slug' => 'midnight-bloom',
                    'name' => 'Midnight Bloom',
                    'name_lead' => 'Midnight',
                    'name_tail' => 'Bloom',
                    'number' => '02',
                    'fleece' => 'Charcoal',
                    'dot_hex' => '#8E63B8',
                    'threads' => 'Violet, lilac, sage green',
                    'price_minor' => 12000,
                    'short' => 'Sprigs of lavender climb both sleeves in violet and green thread, set against deep charcoal fleece.',
                    'description' => 'Sprigs of lavender climb both sleeves in violet and green thread, set against deep charcoal fleece. The body stays plain, so the sleeves carry the whole design.',
                    'motif' => 'Lavender sprigs',
                    'motif_note' => 'Sprays that curve in toward the chest.',
                    'art_heading_lead' => 'Lavender,',
                    'art_heading_tail' => 'mirrored.',
                    'story' => 'Lavender sprigs rise from the cuff and curve toward the shoulder, drawn in violet and lilac with sage green stems. One half runs down each sleeve.',
                    'close_heading_lead' => 'Every bud,',
                    'close_heading_tail' => 'in thread.',
                    'position' => 1,
                    'is_active' => true,
                    'is_featured' => true,
                    'published_at' => now(),
                ],
                'images' => [
                    [
                        'role' => ImageRole::Hoodie,
                        'path' => 'products/bloom-hoodie.jpg',
                        'alt' => 'Midnight Bloom hoodie in charcoal with lavender embroidered sleeves',
                        'position' => 0,
                    ],
                    [
                        'role' => ImageRole::Pair,
                        'path' => 'products/bloom-pair.webp',
                        'alt' => 'Artwork, both sleeves',
                        'position' => 0,
                    ],
                    ['role' => ImageRole::Gallery, 'path' => 'products/bloom-hoodie.jpg', 'alt' => 'The hoodie, front', 'position' => 0],
                    ['role' => ImageRole::Gallery, 'path' => 'products/bloom-sleeve-left.jpg', 'alt' => 'Left sleeve embroidery', 'position' => 1],
                    ['role' => ImageRole::Gallery, 'path' => 'products/bloom-sleeve-right.jpg', 'alt' => 'Right sleeve embroidery', 'position' => 2],
                    ['role' => ImageRole::Gallery, 'path' => 'products/bloom-detail.jpg', 'alt' => 'Lavender bud detail', 'position' => 3],
                    ['role' => ImageRole::Gallery, 'path' => 'products/bloom-pair.webp', 'alt' => 'Artwork, both sleeves', 'position' => 4],
                    [
                        'role' => ImageRole::Figure,
                        'path' => 'products/bloom-pair.webp',
                        'alt' => 'Artwork, both sleeves',
                        'caption' => '1 · The artwork',
                        'note' => 'Both sleeves, drawn flat.',
                        'ratio' => ImageRatio::ThreeByFour,
                        'is_plain' => true,
                        'position' => 0,
                    ],
                    [
                        'role' => ImageRole::Figure,
                        'path' => 'products/bloom-sleeve-right.jpg',
                        'alt' => 'Sleeve stitched',
                        'caption' => '2 · On the sleeve',
                        'note' => 'The same sprigs in thread, from cuff to shoulder.',
                        'ratio' => ImageRatio::ThreeByFour,
                        'focal_position' => '50% 20%',
                        'position' => 1,
                    ],
                    [
                        'role' => ImageRole::Figure,
                        'path' => 'products/bloom-detail.jpg',
                        'alt' => 'Lavender bud close-up',
                        'caption' => '3 · Up close',
                        'note' => 'Buds raised off the charcoal fleece.',
                        'ratio' => ImageRatio::OneByOne,
                        'focal_position' => '50% 50%',
                        'position' => 2,
                    ],
                ],
            ],
        ];
    }
}
