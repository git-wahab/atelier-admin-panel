<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One or more cart lines could not be bought, discovered inside the order
 * transaction with the variant rows locked.
 *
 * Every failing line is carried, not just the first: a customer with three
 * unavailable lines should be told about all three in one response rather than
 * discover them one request at a time.
 */
class CartConflict extends Exception
{
    /**
     * @param  array<int, array{slug: string, size: string, reason: string, available?: int}>  $problems
     */
    public function __construct(public readonly array $problems)
    {
        parent::__construct('Some items are no longer available');
    }

    public function toResponse(Request $request): JsonResponse
    {
        return new JsonResponse([
            'message' => $this->getMessage(),
            'errors' => $this->problems,
        ], 409);
    }
}
