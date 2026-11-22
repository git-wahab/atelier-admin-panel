<?php

namespace App\Enums;

use App\Support\Money;

/**
 * Why a code was not honoured. The checks run in a fixed order and the first
 * failure is the one reported, chosen so the message a visitor sees is the
 * most useful one rather than the first that happens to fail.
 */
enum DiscountFailureReason: string
{
    case NotFound = 'not_found';
    case Inactive = 'inactive';
    case NotStarted = 'not_started';
    case Expired = 'expired';
    case Exhausted = 'exhausted';
    case BelowMinimum = 'below_minimum';

    public function message(?int $minSubtotalMinor = null): string
    {
        return match ($this) {
            self::NotFound => 'This code is not recognised',
            self::Inactive => 'This code is no longer available',
            self::NotStarted => 'This code is not active yet',
            self::Expired => 'This code has expired',
            self::Exhausted => 'This code has been fully redeemed',
            self::BelowMinimum => sprintf(
                'Spend %s to use this code',
                Money::format($minSubtotalMinor ?? 0),
            ),
        };
    }
}
