<?php

namespace App\Http\Resources;

use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One size in the picker.
 *
 * `stock` itself is never sent. A shopper needs to know whether they can buy
 * the size, not how many are left, and a public count of remaining units is a
 * competitor's inventory feed.
 *
 * @mixin ProductVariant
 */
class ProductVariantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'size' => $this->size,
            'inStock' => $this->isInStock(),
            'price' => $this->resolvedPriceMinor(),
        ];
    }
}
