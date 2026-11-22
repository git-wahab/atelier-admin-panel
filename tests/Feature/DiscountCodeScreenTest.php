<?php

use App\Enums\DiscountState;
use App\Enums\DiscountType;
use App\Models\DiscountCode;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function discountFields(array $overrides = []): array
{
    return array_merge([
        'code' => 'WINTER10',
        'type' => DiscountType::Percent->value,
        'value' => 10,
        'min_subtotal' => '',
        'max_redemptions' => '',
        'starts_at' => '',
        'ends_at' => '',
        'is_active' => '1',
    ], $overrides);
}

it('stores a percentage as the number typed', function () {
    $this->post(route('admin.discounts.store'), discountFields(['value' => 15]))
        ->assertSessionHasNoErrors();

    $discount = DiscountCode::query()->sole();

    expect($discount->type)->toBe(DiscountType::Percent)
        ->and($discount->value)->toBe(15)
        ->and($discount->discountFor(20000))->toBe(3000);
});

/* The same column, the other meaning: money, in minor units. */
it('stores a fixed amount in minor units', function () {
    $this->post(route('admin.discounts.store'), discountFields([
        'code' => 'TENOFF',
        'type' => DiscountType::Fixed->value,
        'value' => '10.00',
    ]))->assertSessionHasNoErrors();

    $discount = DiscountCode::query()->sole();

    expect($discount->value)->toBe(1000)
        ->and($discount->discountFor(20000))->toBe(1000);
});

it('uppercases the code it is given', function () {
    $this->post(route('admin.discounts.store'), discountFields(['code' => 'winter10']))
        ->assertSessionHasNoErrors();

    expect(DiscountCode::query()->sole()->code)->toBe('WINTER10');
});

it('refuses a second code with the same letters in another case', function () {
    DiscountCode::factory()->create(['code' => 'WINTER10']);

    $this->post(route('admin.discounts.store'), discountFields(['code' => 'winter10']))
        ->assertSessionHasErrors('code');
});

it('holds a percentage to a hundred', function () {
    $this->post(route('admin.discounts.store'), discountFields(['value' => 150]))
        ->assertSessionHasErrors('value');
});

it('refuses a window that ends before it starts', function () {
    $this->post(route('admin.discounts.store'), discountFields([
        'starts_at' => now()->addWeek()->format('Y-m-d\TH:i'),
        'ends_at' => now()->format('Y-m-d\TH:i'),
    ]))->assertSessionHasErrors('ends_at');
});

it('lands on the edit screen once a code exists', function () {
    $this->post(route('admin.discounts.store'), discountFields())
        ->assertRedirect(route('admin.discounts.edit', DiscountCode::query()->sole()));
});

it('converts the stored amount back for the box it came from', function () {
    $discount = DiscountCode::factory()->create([
        'type' => DiscountType::Fixed,
        'value' => 2550,
    ]);

    $this->get(route('admin.discounts.edit', $discount))
        ->assertOk()
        ->assertSee('value="25.50"', escape: false);
});

it('never offers the redemption count as a field', function () {
    $discount = DiscountCode::factory()->create(['times_redeemed' => 4]);

    $content = $this->get(route('admin.discounts.edit', $discount))->assertOk()->getContent();

    expect($content)->toContain('>4<')
        ->and($content)->not->toContain('name="times_redeemed"');
});

it('ignores a redemption count somebody posts anyway', function () {
    $discount = DiscountCode::factory()->create(['times_redeemed' => 4]);

    $this->put(route('admin.discounts.update', $discount), discountFields([
        'code' => $discount->code,
        'times_redeemed' => 999,
    ]))->assertSessionHasNoErrors();

    expect($discount->fresh()->times_redeemed)->toBe(4);
});

it('refuses to delete a code that orders point at', function () {
    $discount = DiscountCode::factory()->create(['times_redeemed' => 2]);

    $this->delete(route('admin.discounts.destroy', $discount))
        ->assertSessionHas('error');

    expect($discount->fresh())->not->toBeNull();
});

it('deletes a code nobody has used', function () {
    $discount = DiscountCode::factory()->create(['times_redeemed' => 0]);

    $this->delete(route('admin.discounts.destroy', $discount))
        ->assertRedirect(route('admin.discounts.index'));

    expect(DiscountCode::query()->count())->toBe(0);
});

/*
 * The badge on a row and the filter that claims to select it are two
 * expressions of one rule — one in PHP, one in SQL. This is what stops them
 * drifting: every row, in every state, selected by exactly the filter its own
 * badge names.
 */
it('filters by the state each row says it is in', function () {
    $rows = [
        [DiscountState::Inactive, DiscountCode::factory()->create(['code' => 'OFF', 'is_active' => false])],
        [DiscountState::Scheduled, DiscountCode::factory()->create([
            'code' => 'SOON', 'starts_at' => now()->addWeek(),
        ])],
        [DiscountState::Expired, DiscountCode::factory()->create([
            'code' => 'GONE', 'ends_at' => now()->subDay(),
        ])],
        [DiscountState::Exhausted, DiscountCode::factory()->create([
            'code' => 'USEDUP', 'max_redemptions' => 2, 'times_redeemed' => 2,
        ])],
        [DiscountState::Active, DiscountCode::factory()->create([
            'code' => 'LIVE', 'starts_at' => now()->subDay(), 'ends_at' => now()->addWeek(),
            'max_redemptions' => 5, 'times_redeemed' => 1,
        ])],
    ];

    foreach ($rows as [$state, $discount]) {
        expect($discount->state())->toBe($state, "{$discount->code} reads as the wrong state");

        $selected = $this->get(route('admin.discounts.index', ['state' => $state->value]))
            ->assertOk()
            ->viewData('discounts');

        expect($selected->pluck('code')->all())->toBe(
            [$discount->code],
            "the {$state->value} filter selected the wrong rows",
        );
    }
});

it('shows every code when no state is chosen', function () {
    DiscountCode::factory()->create(['code' => 'OFF', 'is_active' => false]);
    DiscountCode::factory()->create(['code' => 'LIVE']);

    $this->get(route('admin.discounts.index'))
        ->assertOk()
        ->assertSee('OFF')
        ->assertSee('LIVE');
});

it('finds a code without regard to case', function () {
    DiscountCode::factory()->create(['code' => 'WINTER10']);
    DiscountCode::factory()->create(['code' => 'SUMMER20']);

    $rows = $this->get(route('admin.discounts.index', ['q' => 'winter']))
        ->assertOk()
        ->viewData('discounts');

    expect($rows->pluck('code')->all())->toBe(['WINTER10']);
});
