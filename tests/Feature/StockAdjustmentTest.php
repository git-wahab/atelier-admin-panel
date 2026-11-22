<?php

use App\Enums\StockAdjustmentReason;
use App\Models\ProductVariant;
use App\Models\User;

it('records the before and after values against a reason', function () {
    $staff = User::factory()->create();
    $variant = ProductVariant::factory()->create(['stock' => 10]);

    $adjustment = $variant->adjustStock(5, StockAdjustmentReason::Delivery, $staff, note: 'Two boxes in.');

    expect($variant->fresh()->stock)->toBe(15)
        ->and($adjustment->stock_before)->toBe(10)
        ->and($adjustment->stock_after)->toBe(15)
        ->and($adjustment->delta)->toBe(5)
        ->and($adjustment->reason)->toBe(StockAdjustmentReason::Delivery)
        ->and($adjustment->user_id)->toBe($staff->getKey())
        ->and($adjustment->note)->toBe('Two boxes in.');
});

it('decrements on a negative delta', function () {
    $variant = ProductVariant::factory()->create(['stock' => 10]);

    $variant->adjustStock(-3, StockAdjustmentReason::Damage);

    expect($variant->fresh()->stock)->toBe(7);
});

it('refuses to drive stock below zero', function () {
    $variant = ProductVariant::factory()->create(['stock' => 2]);

    $adjustment = $variant->adjustStock(-10, StockAdjustmentReason::Stocktake);

    expect($variant->fresh()->stock)->toBe(0)
        ->and($adjustment->stock_after)->toBe(0)
        ->and($adjustment->delta)->toBe(-2);
});

it('updates the model in memory as well as the row', function () {
    $variant = ProductVariant::factory()->create(['stock' => 10]);

    $variant->adjustStock(4, StockAdjustmentReason::Delivery);

    expect($variant->stock)->toBe(14)
        ->and($variant->isDirty())->toBeFalse();
});

it('leaves a trail in order, newest first', function () {
    $variant = ProductVariant::factory()->create(['stock' => 0]);

    $variant->adjustStock(10, StockAdjustmentReason::Delivery);
    $variant->adjustStock(-1, StockAdjustmentReason::Damage);

    expect($variant->stockAdjustments()->count())->toBe(2)
        ->and($variant->stockAdjustments()->first()->reason)->toBe(StockAdjustmentReason::Damage);
});

it('offers staff only the reasons they may pick by hand', function () {
    expect(StockAdjustmentReason::staffSelectable())
        ->not->toContain(StockAdjustmentReason::OrderPlaced)
        ->not->toContain(StockAdjustmentReason::OrderCancelled)
        ->toHaveCount(5);
});
