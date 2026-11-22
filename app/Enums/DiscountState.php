<?php

namespace App\Enums;

use App\Models\DiscountCode;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a code is doing right now, derived from five columns rather than stored
 * in one.
 *
 * The states are ordered and mutually exclusive: a code is in the first one
 * whose condition it meets, so a deactivated code that has also run out reads
 * as inactive, which is the thing a person would do something about.
 *
 * Each case carries both halves — the test against a loaded row, and the same
 * rule as SQL for the index filter — so the badge on a row and the filter that
 * claims to select it cannot drift apart. `DiscountCodeScreenTest` holds them
 * to each other.
 */
enum DiscountState: string
{
    case Inactive = 'inactive';
    case Scheduled = 'scheduled';
    case Expired = 'expired';
    case Exhausted = 'exhausted';
    case Active = 'active';

    public function label(): string
    {
        return match ($this) {
            self::Inactive => 'Inactive',
            self::Scheduled => 'Scheduled',
            self::Expired => 'Expired',
            self::Exhausted => 'Exhausted',
            self::Active => 'Active',
        };
    }

    /**
     * The attention tones, never the order ones: `status-*` is named per order
     * state and means nothing outside one.
     */
    public function badgeVariant(): string
    {
        return match ($this) {
            self::Inactive => 'neutral',
            self::Scheduled => 'warning',
            self::Expired => 'neutral',
            self::Exhausted => 'danger',
            self::Active => 'success',
        };
    }

    /**
     * Narrows a query to the codes in this state, excluding the states above
     * it so the five selections partition the table.
     *
     * @param  Builder<DiscountCode>  $query
     */
    public function constrain(Builder $query): void
    {
        $now = now();

        /* Everything but Inactive is a live code, so they all start here. */
        if ($this !== self::Inactive) {
            $query->where('is_active', true);
        }

        match ($this) {
            self::Inactive => $query->where('is_active', false),

            self::Scheduled => $query->whereNotNull('starts_at')->where('starts_at', '>', $now),

            self::Expired => $query
                ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                ->whereNotNull('ends_at')
                ->where('ends_at', '<', $now),

            self::Exhausted => $query
                ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
                ->whereNotNull('max_redemptions')
                ->whereColumn('times_redeemed', '>=', 'max_redemptions'),

            self::Active => $query
                ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
                ->where(fn (Builder $q) => $q->whereNull('max_redemptions')
                    ->orWhereColumn('times_redeemed', '<', 'max_redemptions')),
        };
    }
}
