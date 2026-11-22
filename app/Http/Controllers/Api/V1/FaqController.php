<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\FaqResource;
use App\Models\Faq;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FaqController extends Controller
{
    /**
     * Active entries in the editor's order. Not paginated: the list is the
     * length of a page of questions, and a page size would be a parameter
     * nobody would ever send.
     */
    public function __invoke(Request $request): JsonResponse
    {
        return new JsonResponse([
            'data' => FaqResource::collection(Faq::query()->active()->get())->resolve($request),
        ]);
    }
}
