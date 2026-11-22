<?php

namespace App\Enums;

enum ContactMessageStatus: string
{
    case New = 'new';
    case Handled = 'handled';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Handled => 'Handled',
        };
    }

    /**
     * The attention tones, not the order ones: `status-*` is named per order
     * state, and a new message painted `awaiting` would give that colour a
     * second meaning on a panel that shows both.
     */
    public function badgeVariant(): string
    {
        return match ($this) {
            self::New => 'warning',
            self::Handled => 'success',
        };
    }
}
