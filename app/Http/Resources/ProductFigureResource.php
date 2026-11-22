<?php

namespace App\Http\Resources;

use App\Models\ProductImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A numbered plate on the product page, with its caption and note.
 *
 * `plain` and `position` are always present, even when they carry the default
 * and null. The whole reason this API has two fixed shapes rather than a
 * sparse-fieldset scheme is that a fixed shape types cleanly in TypeScript,
 * and a key that appears only sometimes gives back the optionality that was
 * being avoided.
 *
 * @mixin ProductImage
 */
class ProductFigureResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'src' => $this->url(),
            'alt' => $this->alt,
            'caption' => $this->caption,
            'note' => $this->note,
            'ratio' => $this->ratio?->value,
            'plain' => (bool) $this->is_plain,
            'position' => $this->focal_position,
        ];
    }
}
