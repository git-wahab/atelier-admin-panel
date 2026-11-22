<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The product page's one request.
 *
 * The card fields repeat here, and `related` and `collections` are resolved
 * rather than referenced, so rendering a product needs exactly one round trip
 * rather than one plus a fan-out.
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...(new ProductCardResource($this->resource))->toArray($request),

            'description' => $this->description,
            'story' => $this->story,

            /*
             * Two lines, because the storefront sets them on separate lines
             * with the second indented. Sending one string would make the
             * break a guess the layout has to make from punctuation.
             */
            'artHeading' => array_values(array_filter(
                [$this->art_heading_lead, $this->art_heading_tail],
                fn (?string $part) => $part !== null && $part !== '',
            )),
            'closeHeading' => array_values(array_filter(
                [$this->close_heading_lead, $this->close_heading_tail],
                fn (?string $part) => $part !== null && $part !== '',
            )),

            'pair' => $this->pairImage?->url(),

            /*
             * This product's own sizes, in picker order — not the global set
             * from `GET /settings`. The global one is the default for a new
             * product and the column order of the admin's variant matrix;
             * across a larger catalogue it stops describing any particular
             * product, and a picker built from it offers sizes this design
             * does not come in.
             */
            'sizes' => $this->activeVariants->pluck('size')->values()->all(),

            'variants' => ProductVariantResource::collection($this->activeVariants),
            'gallery' => ImageResource::collection($this->galleryImages),
            'figures' => ProductFigureResource::collection($this->figureImages),

            'collections' => $this->collections->map(fn ($collection) => [
                'slug' => $collection->slug,
                'name' => $collection->name,
            ])->values()->all(),

            'related' => ProductCardResource::collection($this->related),
        ];
    }
}
