<?php

use App\Enums\StockAdjustmentReason;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockAdjustment;
use App\Models\User;

beforeEach(function () {
    $this->staff = User::factory()->create();
    $this->actingAs($this->staff);
    $this->product = Product::factory()->create(['price_minor' => 12000]);
});

/**
 * One row of the repeating form, with everything the request requires.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function variantRow(array $overrides = []): array
{
    return array_merge([
        'size' => 'M',
        'sku' => '',
        'price' => '',
        'reason' => '',
        'stock' => 0,
        'note' => '',
        'is_active' => '1',
        'position' => 0,
        'remove' => '0',
    ], $overrides);
}

it('lists a product&rsquo;s sizes in position order', function () {
    ProductVariant::factory()->for($this->product)->create(['size' => 'L', 'position' => 1]);
    ProductVariant::factory()->for($this->product)->create(['size' => 'S', 'position' => 0]);

    $response = $this->get(route('admin.products.edit', $this->product));

    $response->assertOk();
    expect($response->getContent())
        ->toContain('Sizes')
        ->and(strpos($response->getContent(), 'value="S"'))
        ->toBeLessThan(strpos($response->getContent(), 'value="L"'));
});

it('saves a size&rsquo;s sku, override, active flag and position', function () {
    $variant = ProductVariant::factory()->for($this->product)->create([
        'size' => 'M', 'sku' => null, 'price_minor' => null, 'is_active' => true, 'position' => 0,
    ]);

    $this->put(route('admin.products.variants', $this->product), [
        'variants' => [variantRow([
            'id' => $variant->id,
            'sku' => 'WCB-M',
            'price' => '130.50',
            'is_active' => '0',
            'position' => 3,
            'stock' => $variant->stock,
        ])],
    ])->assertRedirect();

    expect($variant->fresh())
        ->sku->toBe('WCB-M')
        ->price_minor->toBe(13050)
        ->is_active->toBeFalse()
        ->position->toBe(3);
});

it('clears a price override when the field is emptied', function () {
    $variant = ProductVariant::factory()->for($this->product)->create(['price_minor' => 13000]);

    $this->put(route('admin.products.variants', $this->product), [
        'variants' => [variantRow([
            'id' => $variant->id,
            'size' => $variant->size,
            'price' => '',
            'stock' => $variant->stock,
        ])],
    ]);

    expect($variant->fresh()->price_minor)->toBeNull();
});

/*
 * The point of the whole screen: a count never moves without a row saying who
 * moved it, from what to what, and why.
 */
it('records who changed a stock count, the figures either side and the reason', function () {
    $variant = ProductVariant::factory()->for($this->product)->create(['size' => 'M', 'stock' => 4]);

    $this->put(route('admin.products.variants', $this->product), [
        'variants' => [variantRow([
            'id' => $variant->id,
            'stock' => 11,
            'reason' => 'delivery',
            'note' => 'Box of seven from the printer.',
        ])],
    ])->assertRedirect();

    expect($variant->fresh()->stock)->toBe(11);

    $adjustment = StockAdjustment::query()->sole();

    expect($adjustment)
        ->stock_before->toBe(4)
        ->stock_after->toBe(11)
        ->delta->toBe(7)
        ->reason->toBe(StockAdjustmentReason::Delivery)
        ->user_id->toBe($this->staff->id)
        ->note->toBe('Box of seven from the printer.');
});

it('leaves no audit row when the count has not moved', function () {
    $variant = ProductVariant::factory()->for($this->product)->create(['stock' => 4]);

    $this->put(route('admin.products.variants', $this->product), [
        'variants' => [variantRow([
            'id' => $variant->id,
            'size' => $variant->size,
            'stock' => 4,
            'reason' => 'stocktake',
        ])],
    ]);

    expect(StockAdjustment::query()->count())->toBe(0);
});

/*
 * The form holds the field read-only until a reason is picked. This is the same
 * rule stated where a request that never went through the form still meets it.
 */
it('refuses a stock change with no reason, naming both figures', function () {
    $variant = ProductVariant::factory()->for($this->product)->create(['size' => 'M', 'stock' => 4]);

    $this->from(route('admin.products.edit', $this->product))
        ->put(route('admin.products.variants', $this->product), [
            'variants' => [variantRow(['id' => $variant->id, 'stock' => 11])],
        ])
        ->assertSessionHasErrors('variants.0.reason');

    expect(session('errors')->first('variants.0.reason'))
        ->toContain('from 4 to 11')
        ->and($variant->fresh()->stock)->toBe(4);
});

/*
 * The ordinary save: one row edited, the rest sent back as they stand. Every
 * untouched row has to pass without a reason, or the screen is unusable the
 * moment a product has more than one size.
 */
it('asks for no reason from the rows whose counts have not moved', function () {
    $variants = collect(['XS' => 0, 'S' => 2, 'M' => 10, 'L' => 7])->map(
        fn (int $stock, string $size) => ProductVariant::factory()->for($this->product)->create([
            'size' => $size,
            'stock' => $stock,
        ]),
    )->values();

    $rows = $variants->map(fn (ProductVariant $variant, int $index) => variantRow([
        'id' => (string) $variant->getKey(),
        'size' => $variant->size,
        'stock' => (string) $variant->stock,
        'position' => (string) $index,
    ]))->all();

    $this->put(route('admin.products.variants', $this->product), ['variants' => $rows])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(StockAdjustment::query()->count())->toBe(0);
    expect($this->product->variants()->pluck('stock', 'size')->all())
        ->toBe(['XS' => 0, 'S' => 2, 'M' => 10, 'L' => 7]);
});

it('opens a new size empty and counts its opening stock in as an adjustment', function () {
    $this->put(route('admin.products.variants', $this->product), [
        'variants' => [variantRow([
            'size' => 'XL',
            'stock' => 6,
            'reason' => 'delivery',
        ])],
    ])->assertRedirect();

    $variant = $this->product->variants()->sole();

    expect($variant)->size->toBe('XL')->stock->toBe(6);
    expect($variant->stockAdjustments()->sole())
        ->stock_before->toBe(0)
        ->stock_after->toBe(6)
        ->delta->toBe(6);
});

it('needs a reason for a new size that opens with stock', function () {
    $this->put(route('admin.products.variants', $this->product), [
        'variants' => [variantRow(['size' => 'XL', 'stock' => 6])],
    ])->assertSessionHasErrors('variants.0.reason');

    expect($this->product->variants()->count())->toBe(0);
});

it('creates a new size with no stock and no reason', function () {
    $this->put(route('admin.products.variants', $this->product), [
        'variants' => [variantRow(['size' => 'XL', 'stock' => 0])],
    ])->assertRedirect();

    expect($this->product->variants()->sole())->size->toBe('XL')->stock->toBe(0);
    expect(StockAdjustment::query()->count())->toBe(0);
});

/*
 * A row on its way out is not validated at all, so a size being deleted cannot
 * fail a rule about a field the staff member is removing anyway — and the size
 * it frees is available to another row in the same submission.
 */
it('removes a ticked row and lets the same submission reuse its size', function () {
    $old = ProductVariant::factory()->for($this->product)->create(['size' => 'M', 'sku' => 'OLD-M']);

    $this->put(route('admin.products.variants', $this->product), [
        'variants' => [
            variantRow(['id' => $old->id, 'size' => '', 'position' => '', 'stock' => '', 'remove' => '1']),
            variantRow(['size' => 'M', 'sku' => 'OLD-M']),
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(ProductVariant::query()->whereKey($old->id)->exists())->toBeFalse();
    expect($this->product->variants()->sole())->size->toBe('M')->sku->toBe('OLD-M');
});

it('refuses two rows claiming the same size, naming the row', function () {
    $this->put(route('admin.products.variants', $this->product), [
        'variants' => [
            variantRow(['size' => 'M', 'position' => 0]),
            variantRow(['size' => 'm', 'position' => 1]),
        ],
    ])->assertSessionHasErrors('variants.1.size');

    expect(session('errors')->first('variants.1.size'))->toContain('row 1');
});

it('refuses a sku another product already uses', function () {
    $other = Product::factory()->create();
    ProductVariant::factory()->for($other)->create(['sku' => 'TAKEN-M']);

    $this->put(route('admin.products.variants', $this->product), [
        'variants' => [variantRow(['sku' => 'TAKEN-M'])],
    ])->assertSessionHasErrors('variants.0.sku');
});

it('refuses a row naming a variant of another product', function () {
    $other = ProductVariant::factory()->for(Product::factory())->create();

    $this->put(route('admin.products.variants', $this->product), [
        'variants' => [variantRow(['id' => $other->id])],
    ])->assertSessionHasErrors('variants.0.id');
});

it('holds the stock field read-only until a reason is picked', function () {
    ProductVariant::factory()->for($this->product)->create(['size' => 'M']);

    $content = $this->get(route('admin.products.edit', $this->product))->getContent();

    expect($content)
        ->toContain('x-bind:readonly="! reason"')
        ->toContain('x-model="reason"')
        ->toContain('variants[0][stock]')
        ->toContain('variants[0][id]');
});

it('offers only the reasons a staff member may pick', function () {
    ProductVariant::factory()->for($this->product)->create();

    $content = $this->get(route('admin.products.edit', $this->product))->getContent();

    expect($content)
        ->toContain('value="delivery"')
        ->toContain('value="stocktake"')
        ->toContain('value="correction"')
        // The order reasons are written by the order transaction, never picked.
        ->not->toContain('value="order_placed"')
        ->not->toContain('value="order_cancelled"');
});

it('turns a variant field error into a message beside that row', function () {
    $variant = ProductVariant::factory()->for($this->product)->create(['size' => 'M', 'stock' => 2]);

    $this->followingRedirects()
        ->from(route('admin.products.edit', $this->product))
        ->put(route('admin.products.variants', $this->product), [
            'variants' => [variantRow(['id' => $variant->id, 'stock' => 9])],
        ])
        ->assertOk()
        ->assertSee('Pick a reason for moving the stock from 2 to 9.');
});

/*
 * A fieldset will not shrink below its content's min-content width, so the one
 * holding the sizes table has to be told it may. Without it the page itself
 * scrolls sideways on a phone instead of the table scrolling in its card —
 * which no static check can see, and a browser showed.
 */
it('lets the sizes fieldset shrink below the table it holds', function () {
    ProductVariant::factory()->for($this->product)->create();

    expect($this->get(route('admin.products.edit', $this->product))->getContent())
        ->toMatch('/<fieldset[^>]*class="min-w-0"/');
});

/*
 * Laravel flashes the original request input, not the form request's merged
 * bag, so the form re-renders every submitted row at its original index. A
 * request that renumbered the kept rows put each message one row out of step
 * — the message landed on the row being deleted while the row that was
 * actually wrong showed nothing.
 */
it('puts a message on the row it is about, even beside one being removed', function () {
    $going = ProductVariant::factory()->for($this->product)->create(['size' => 'S', 'stock' => 0]);
    $wrong = ProductVariant::factory()->for($this->product)->create(['size' => 'M', 'stock' => 2]);

    $this->put(route('admin.products.variants', $this->product), [
        'variants' => [
            variantRow(['id' => $going->id, 'size' => 'S', 'stock' => '0', 'remove' => '1']),
            variantRow(['id' => $wrong->id, 'size' => 'M', 'stock' => '9', 'position' => 1]),
        ],
    ])->assertSessionHasErrors('variants.1.reason');

    $errors = session('errors');

    expect($errors->first('variants.1.reason'))->toContain('from 2 to 9')
        ->and($errors->has('variants.0.reason'))->toBeFalse();
});

it('counts the rows on screen when it says which row holds a size already', function () {
    $this->put(route('admin.products.variants', $this->product), [
        'variants' => [
            variantRow(['size' => 'M', 'remove' => '1']),
            variantRow(['size' => 'L', 'position' => 1]),
            variantRow(['size' => 'L', 'position' => 2]),
        ],
    ])->assertSessionHasErrors('variants.2.size');

    // Row 2 on screen, counting from one, is the second L — not the first
    // kept row, which is what a renumbered set would have named.
    expect(session('errors')->first('variants.2.size'))->toContain('row 2');
});

/*
 * Alpine's x-model writes the component's value into the element when it
 * initialises, so a row whose state started empty would throw away the reason
 * picked and the removal ticked the moment a save came back with an error.
 */
it('brings a row back with the reason picked and the removal ticked', function () {
    $keep = ProductVariant::factory()->for($this->product)->create(['size' => 'S', 'stock' => 1]);
    $going = ProductVariant::factory()->for($this->product)->create(['size' => 'M', 'stock' => 0]);

    $content = $this->followingRedirects()
        ->from(route('admin.products.edit', $this->product))
        ->put(route('admin.products.variants', $this->product), [
            'variants' => [
                // Invalid, so the whole submission comes back.
                variantRow(['id' => $keep->id, 'size' => '', 'stock' => '4', 'reason' => 'delivery']),
                variantRow(['id' => $going->id, 'size' => 'M', 'stock' => '0', 'remove' => '1', 'position' => 1]),
            ],
        ])
        ->assertOk()
        ->getContent();

    expect($content)
        ->toContain('reason: \'delivery\'')
        ->toContain('removed: true');
});

it('says what a save will delete before it deletes it', function () {
    ProductVariant::factory()->for($this->product)->create();

    expect($this->get(route('admin.products.edit', $this->product))->getContent())
        ->toContain('Saving will delete')
        ->toContain('That cannot be undone.')
        ->toContain('x-on:row-removal="countRemoval($event)"');
});
