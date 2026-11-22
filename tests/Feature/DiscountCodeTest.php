<?php

use App\Enums\DiscountFailureReason;
use App\Models\DiscountCode;

it('stores a code uppercase and finds it case-insensitively', function () {
    DiscountCode::factory()->create(['code' => 'welcome10']);

    expect(DiscountCode::first()->code)->toBe('WELCOME10')
        ->and(DiscountCode::findByCode('welcome10'))->not->toBeNull()
        ->and(DiscountCode::findByCode('WeLcOmE10'))->not->toBeNull();
});

it('reports an inactive code', function () {
    $code = DiscountCode::factory()->inactive()->create();

    expect($code->failureFor(36000))->toBe(DiscountFailureReason::Inactive);
});

it('reports a code that has not started', function () {
    $code = DiscountCode::factory()->notStarted()->create();

    expect($code->failureFor(36000))->toBe(DiscountFailureReason::NotStarted);
});

it('reports an expired code', function () {
    $code = DiscountCode::factory()->expired()->create();

    expect($code->failureFor(36000))->toBe(DiscountFailureReason::Expired);
});

it('reports an exhausted code', function () {
    $code = DiscountCode::factory()->exhausted()->create();

    expect($code->failureFor(36000))->toBe(DiscountFailureReason::Exhausted);
});

it('reports a subtotal below the code minimum', function () {
    $code = DiscountCode::factory()->withMinimum(50000)->create();

    expect($code->failureFor(36000))->toBe(DiscountFailureReason::BelowMinimum)
        ->and($code->failureFor(50000))->toBeNull();
});

it('reports the first failure in the fixed order, not the last', function () {
    $code = DiscountCode::factory()->inactive()->expired()->exhausted()->create();

    expect($code->failureFor(1))->toBe(DiscountFailureReason::Inactive);

    $expiredAndExhausted = DiscountCode::factory()->expired()->exhausted()->create();

    expect($expiredAndExhausted->failureFor(1))->toBe(DiscountFailureReason::Expired);
});

it('passes a code with no constraints', function () {
    $code = DiscountCode::factory()->create();

    expect($code->failureFor(36000))->toBeNull()
        ->and($code->isRedeemableFor(36000))->toBeTrue();
});

it('applies a percentage once to the whole subtotal', function () {
    $code = DiscountCode::factory()->percent(10)->create();

    expect($code->discountFor(36000))->toBe(3600);
});

it('rounds a percentage half up to the nearest cent', function () {
    $code = DiscountCode::factory()->percent(15)->create();

    expect($code->discountFor(999))->toBe(150);
});

it('clamps a fixed code to the subtotal so a large code cannot become a refund', function () {
    $code = DiscountCode::factory()->fixed(5000)->create();

    expect($code->discountFor(3000))->toBe(3000)
        ->and($code->discountFor(8000))->toBe(5000);
});

it('clamps a percentage of a hundred to the subtotal exactly', function () {
    $code = DiscountCode::factory()->percent(100)->create();

    expect($code->discountFor(3000))->toBe(3000);
});

it('treats a null max_redemptions as unlimited', function () {
    $code = DiscountCode::factory()->create(['max_redemptions' => null, 'times_redeemed' => 9999]);

    expect($code->isExhausted())->toBeFalse()
        ->and($code->failureFor(1))->toBeNull();
});
