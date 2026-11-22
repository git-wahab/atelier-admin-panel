<?php

namespace App\Enums;

enum DiscountType: string
{
    case Percent = 'percent';
    case Fixed = 'fixed';

    public function label(): string
    {
        return match ($this) {
            self::Percent => 'Percentage off',
            self::Fixed => 'Fixed amount off',
        };
    }

    /**
     * What the `value` column holds for this type. The column is one integer
     * either way, so nothing but the type says which of the two it is.
     */
    public function unit(): string
    {
        return match ($this) {
            self::Percent => 'percent',
            self::Fixed => 'minor units',
        };
    }
}
