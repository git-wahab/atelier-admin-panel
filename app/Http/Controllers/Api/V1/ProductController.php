<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductCardResource;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Support\PublicProductQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $results = (new PublicProductQuery($request))->results();

        return new JsonResponse([
            'data' => ProductCardResource::collection($results->items())->resolve($request),
            ...PublicProductQuery::meta($results),
        ]);
    }

    /**
     * One product, with everything its page renders.
     *
     * A 404 for an unknown, inactive or unpublished slug — all three answer
     * the same way, because the difference between "no such product" and "not
     * published yet" is a fact about the shop's plans, and `generateStaticParams`
     * and `notFound()` already expect exactly this.
     */
    public function show(Request $request, string $slug): JsonResponse
    {
        $product = Product::query()
            ->published()
            ->where('slug', $slug)
            ->with([
                'hoodieImage',
                'pairImage',
                'galleryImages',
                'figureImages',
                'activeVariants',
                'collections',

                /*
                 * Related products are rendered as cards, so they need what a
                 * card needs. Without this the detail page fires two queries
                 * per related product behind a five-minute cache that hides
                 * the cost until the cache is cold.
                 */
                'related.hoodieImage',
                'related.activeVariants',
            ])
            ->first();

        abort_if($product === null, 404);

        return new JsonResponse([
            'data' => (new ProductResource($product))->resolve($request),
        ]);
    }
}
