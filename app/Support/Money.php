<?php

namespace App\Support;

use App\Models\Setting;

/**
 * The one place integer minor units become a string a person reads.
 *
 * The storefront's money() helper carries binary-float artefacts because it
 * formats from a decimal; keeping the server in integers until this boundary
 * means those artefacts never reach a stored total.
 */
class Money
{
    private static ?string $symbol = null;

    public static function format(int $minor): string
    {
        return self::symbol().number_format($minor / 100, 2);
    }

    /**
     * Memoised for the request: a listing of fifty rows would otherwise read
     * the same setting fifty times.
     */
    public static function symbol(): string
    {
        return self::$symbol ??= (string) Setting::value('currency_symbol', '$');
    }

    /**
     * A decimal typed into an admin form, as minor units. Rounds half up so a
     * price of 120.005 cannot store as 12000 on one machine and 12001 on another.
     */
    public static function toMinor(string|float|int $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    /**
     * Minor units as the decimal a number input wants: plain digits and a
     * point, with no symbol and no thousands separator.
     *
     * The inverse of toMinor(), and the other half of keeping the conversion
     * in one place — every admin form that edits a stored amount needs it.
     */
    public static function toDecimal(?int $minor): string
    {
        return $minor === null ? '' : number_format($minor / 100, 2, '.', '');
    }

    public static function forget(): void
    {
        self::$symbol = null;
    }
}
