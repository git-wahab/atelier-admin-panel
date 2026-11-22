<?php

namespace App\Http\Resources;

use App\Models\ProductImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An image as the storefront's `next/image` wants it.
 *
 * The dimensions travel with the source because the layout reserves the space
 * before the file arrives; without them the page reflows as each image loads,
 * which is the shift the storefront's grid was built to avoid.
 *
 * @mixin ProductImage
 */
class ImageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'src' => $this->url(),
            'alt' => $this->alt,
            'width' => $this->width,
            'height' => $this->height,
        ];
    }
}
