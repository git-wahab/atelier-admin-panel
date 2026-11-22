<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CollectionCardResource;
use App\Http\Resources\CollectionResource;
use App\Models\Collection;
use App\Support\PublicProductQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CollectionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $collections = Collection::query()
            ->published()
            ->withCount('publishedProducts')
            ->orderBy('position')
            ->get();

        return new JsonResponse([
            'data' => CollectionCardResource::collection($collections)->resolve($request),
        ]);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $collection = Collection::query()
            ->published()
            ->where('slug', $slug)
            ->withCount('publishedProducts')
            ->first();

        abort_if($collection === null, 404);

        $products = (new PublicProductQuery($request))->results(within: $collection);

        return new JsonResponse([
            'data' => (new CollectionResource($collection, $products))->resolve($request),
            ...PublicProductQuery::meta($products),
        ]);
    }
}
