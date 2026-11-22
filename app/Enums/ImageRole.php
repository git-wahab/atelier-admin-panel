<?php

namespace App\Enums;

enum ImageRole: string
{
    case Hoodie = 'hoodie';
    case Pair = 'pair';
    case Gallery = 'gallery';
    case Figure = 'figure';

    /**
     * Roles a product must carry exactly one of.
     *
     * @return array<int, self>
     */
    public static function singular(): array
    {
        return [self::Hoodie, self::Pair];
    }

    public function isSingular(): bool
    {
        return in_array($this, self::singular(), strict: true);
    }
}
