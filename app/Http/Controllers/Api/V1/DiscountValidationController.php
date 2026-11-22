<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DiscountFailureReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ValidateDiscountRequest;
use App\Models\DiscountCode;
use Illuminate\Http\JsonResponse;

class DiscountValidationController extends Controller
{
    /**
     * What the cart calls while the visitor is still typing.
     *
     * Advisory only. It increments nothing, and its answer can go stale in the
     * seconds before checkout — the authoritative validation is the one inside
     * the order transaction, with the code row locked.
     *
     * Answers 200 either way, because a code that does not exist is a normal
     * outcome of typing one, not a failed request.
     */
    public function __invoke(ValidateDiscountRequest $request): JsonResponse
    {
        $subtotal = $request->integer('subtotal');
        $code = DiscountCode::findByCode($request->string('code')->toString());

        $failure = $code === null
            ? DiscountFailureReason::NotFound
            : $code->failureFor($subtotal);

        if ($failure !== null) {
            return new JsonResponse(['data' => [
                'valid' => false,
                'reason' => $failure->value,
                'message' => $failure->message($code?->min_subtotal_minor),
            ]]);
        }

        $discount = $code->discountFor($subtotal);

        return new JsonResponse(['data' => [
            'valid' => true,
            'code' => $code->code,
            'type' => $code->type->value,
            'discount' => $discount,
            'message' => $code->describeValue().' applied',
        ]]);
    }
}
