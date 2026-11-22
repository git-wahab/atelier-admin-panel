<?php

namespace App\Support;

/**
 * The nine places a figure may be anchored, as the CSS pairs the storefront
 * applies to `object-position`.
 *
 * Nine fixed points rather than a text field: a typed `50% 20%` is a guess
 * nobody can check, and these cover every framing decision a photograph of a
 * hoodie actually needs.
 */
class FocalPoint
{
    /**
     * Keyed by the stored value, so a grid can be rendered from it in order.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        return [
            '0% 0%' => 'Top left',
            '50% 0%' => 'Top',
            '100% 0%' => 'Top right',
            '0% 50%' => 'Left',
            '50% 50%' => 'Centre',
            '100% 50%' => 'Right',
            '0% 100%' => 'Bottom left',
            '50% 100%' => 'Bottom',
            '100% 100%' => 'Bottom right',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_keys(static::all());
    }

    public static function label(?string $point): string
    {
        return static::all()[$point] ?? 'No focal point';
    }
}
