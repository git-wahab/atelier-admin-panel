<?php

namespace App\Enums;

enum ImageRatio: string
{
    case ThreeByFour = '3/4';
    case OneByOne = '1/1';
    case FourByFive = '4/5';

    /**
     * The words a person picks from. They happen to read as the stored value
     * does, but the mapping lives here rather than on the screen, so a ratio
     * named differently later changes in one place.
     */
    public function label(): string
    {
        return match ($this) {
            self::ThreeByFour => '3/4',
            self::OneByOne => '1/1',
            self::FourByFive => '4/5',
        };
    }
}
