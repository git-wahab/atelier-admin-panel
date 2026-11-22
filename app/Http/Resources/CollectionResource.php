<?php

namespace App\Http\Resources;

use App\Models\Collection;
use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The collection page: its own copy, plus its members card-shaped in pivot
 * order.
 *
 * Equivalent to `GET /products?collection={slug}` with the heading and
 * description attached, which saves the storefront a second request when
 * rendering the page.
 *
 * @mixin Collection
 */
class CollectionResource extends JsonResource
{
    /**
     * @param  LengthAwarePaginator<int, Product>  $products
     */
    public function __construct(Collection $resource, private readonly LengthAwarePaginator $products)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...(new CollectionCardResource($this->resource))->toArray($request),
            'description' => $this->description,
            'products' => ProductCardResource::collection($this->products->items()),
        ];
    }
}
