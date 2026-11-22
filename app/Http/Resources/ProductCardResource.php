<?php

namespace App\Http\Resources;

use App\Models\Product;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Enough to render a card, and nothing more.
 *
 * The small payload is the point. With two products it was reasonable to
 * return everything and let the homepage render from one request; at forty it
 * would ship most of a megabyte of story copy the grid never displays, on
 * every cold render. `description`, `story`, the headings, `pair`, `gallery`,
 * `figures` and `variants` live only in the full shape.
 *
 * @mixin Product
 */
class ProductCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'nameLead' => $this->name_lead,
            'nameTail' => $this->name_tail,
            'number' => $this->number,
            'fleece' => $this->fleece,
            'dot' => $this->dot_hex,
            'threads' => $this->threads,
            'short' => $this->short,
            'motif' => $this->motif,
            'motifNote' => $this->motif_note,
            'price' => $this->price_minor,
            'currency' => (string) Setting::value('currency', 'USD'),
            'isFeatured' => (bool) $this->is_featured,

            /*
             * Rolled up from the variants so a card can be marked sold out
             * without carrying the variant array. Advisory, like everything
             * behind a five-minute cache: the authoritative check is the
             * locked read inside the order transaction.
             */
            'inStock' => $this->isInStock(),

            'hoodie' => $this->hoodieImage === null
                ? null
                : new ImageResource($this->hoodieImage),
        ];
    }
}
