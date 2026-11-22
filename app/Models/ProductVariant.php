<?php

namespace App\Models;

use App\Enums\StockAdjustmentReason;
use Database\Factories\ProductVariantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Fillable(['product_id', 'size', 'sku', 'stock', 'price_minor', 'is_active', 'position'])]
class ProductVariant extends Model
{
    /** @use HasFactory<ProductVariantFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stock' => 'integer',
            'price_minor' => 'integer',
            'is_active' => 'boolean',
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<StockAdjustment, $this> */
    public function stockAdjustments(): HasMany
    {
        return $this->hasMany(StockAdjustment::class)->latest('created_at');
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    #[Scope]
    protected function inStock(Builder $query): void
    {
        $query->where('stock', '>', 0);
    }

    /**
     * The price actually charged for this size: the variant's override when it
     * has one, the product's base price otherwise. The API sends this resolved
     * figure so the storefront never has to pick.
     */
    public function resolvedPriceMinor(): int
    {
        return $this->price_minor ?? $this->product->price_minor;
    }

    public function isInStock(): bool
    {
        return $this->stock > 0;
    }

    /**
     * The only sanctioned way to write stock. Records the before and after
     * values against a reason so a count that disagrees with the shelf stays
     * explainable after the fact.
     */
    public function adjustStock(
        int $delta,
        StockAdjustmentReason $reason,
        ?User $by = null,
        ?Order $order = null,
        ?string $note = null,
    ): StockAdjustment {
        return DB::transaction(function () use ($delta, $reason, $by, $order, $note) {
            $fresh = static::query()->lockForUpdate()->findOrFail($this->getKey());

            $before = $fresh->stock;
            $after = max(0, $before + $delta);

            $fresh->forceFill(['stock' => $after])->save();
            $this->setAttribute('stock', $after)->syncOriginalAttribute('stock');

            return $this->stockAdjustments()->create([
                'user_id' => $by?->getKey(),
                'order_id' => $order?->getKey(),
                'reason' => $reason->value,
                'stock_before' => $before,
                'stock_after' => $after,
                'delta' => $after - $before,
                'note' => $note,
            ]);
        });
    }

    /**
     * The key the cart resolves against: a slug and size pair.
     */
    public function cartKey(): string
    {
        return $this->product->slug.'|'.$this->size;
    }
}
