<?php

namespace App\Models;

use App\Enums\DiscountFailureReason;
use App\Enums\DiscountType;
use Database\Factories\DiscountCodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code', 'type', 'value', 'min_subtotal_minor', 'max_redemptions',
    'times_redeemed', 'starts_at', 'ends_at', 'is_active',
])]
class DiscountCode extends Model
{
    /** @use HasFactory<DiscountCodeFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => DiscountType::class,
            'value' => 'integer',
            'min_subtotal_minor' => 'integer',
            'max_redemptions' => 'integer',
            'times_redeemed' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Stored uppercase so the unique index does the case-insensitive work.
     *
     * @return Attribute<string, string>
     */
    protected function code(): Attribute
    {
        return Attribute::set(fn (string $value): string => strtoupper(trim($value)));
    }

    public static function findByCode(string $code): ?self
    {
        return static::query()->where('code', strtoupper(trim($code)))->first();
    }

    /**
     * The first check this code fails for the given subtotal, or null when it
     * is good. Order matters and is fixed by the spec.
     */
    public function failureFor(int $subtotalMinor): ?DiscountFailureReason
    {
        if (! $this->is_active) {
            return DiscountFailureReason::Inactive;
        }

        if ($this->starts_at !== null && $this->starts_at->isFuture()) {
            return DiscountFailureReason::NotStarted;
        }

        if ($this->ends_at !== null && $this->ends_at->isPast()) {
            return DiscountFailureReason::Expired;
        }

        if ($this->max_redemptions !== null && $this->times_redeemed >= $this->max_redemptions) {
            return DiscountFailureReason::Exhausted;
        }

        if ($this->min_subtotal_minor !== null && $subtotalMinor < $this->min_subtotal_minor) {
            return DiscountFailureReason::BelowMinimum;
        }

        return null;
    }

    public function isRedeemableFor(int $subtotalMinor): bool
    {
        return $this->failureFor($subtotalMinor) === null;
    }

    /**
     * What this code is worth against a subtotal. The percentage is applied
     * once to the whole, never per line, and the result is clamped to the
     * subtotal so a large fixed code cannot become a refund.
     */
    public function discountFor(int $subtotalMinor): int
    {
        $raw = match ($this->type) {
            DiscountType::Percent => (int) round($subtotalMinor * $this->value / 100),
            DiscountType::Fixed => $this->value,
        };

        return min($raw, $subtotalMinor);
    }

    public function isExhausted(): bool
    {
        return $this->max_redemptions !== null && $this->times_redeemed >= $this->max_redemptions;
    }

    public function describeValue(): string
    {
        return match ($this->type) {
            DiscountType::Percent => $this->value.'% off',
            DiscountType::Fixed => Setting::value('currency_symbol', '$').number_format($this->value / 100, 2).' off',
        };
    }
}
