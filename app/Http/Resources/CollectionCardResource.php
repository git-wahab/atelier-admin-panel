<?php

namespace App\Http\Resources;

use App\Models\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * A collection as the nav and the collection index need it: a name, a link and
 * a count, with no member products attached.
 *
 * @mixin Collection
 */
class CollectionCardResource extends JsonResource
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
            'short' => $this->short,
            'heroImage' => $this->heroImage(),

            /*
             * Counted over published members only, so a collection holding six
             * products of which two are drafts does not promise six and then
             * render four.
             */
            'productCount' => $this->whenCounted(
                'publishedProducts',
                fn () => (int) $this->published_products_count,
                fn () => $this->publishedProducts()->count(),
            ),
        ];
    }

    /**
     * A collection stores only a path, so unlike a product image there is no
     * stored alt text and no stored dimensions. The shape is kept for the
     * storefront's sake and the name stands in for the alt text, which at
     * least names what the picture is of.
     *
     * @return array<string, mixed>|null
     */
    private function heroImage(): ?array
    {
        if ($this->hero_image_path === null) {
            return null;
        }

        return [
            'src' => Storage::disk(config('filesystems.default'))->url($this->hero_image_path),
            'alt' => $this->name,
            'width' => null,
            'height' => null,
        ];
    }
}
