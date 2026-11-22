<?php

namespace App\Enums;

enum StockAdjustmentReason: string
{
    case Delivery = 'delivery';
    case Stocktake = 'stocktake';
    case Damage = 'damage';
    case Return = 'return';
    case Correction = 'correction';
    case OrderPlaced = 'order_placed';
    case OrderCancelled = 'order_cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Delivery => 'Delivery',
            self::Stocktake => 'Stocktake',
            self::Damage => 'Damage',
            self::Return => 'Return',
            self::Correction => 'Correction',
            self::OrderPlaced => 'Order placed',
            self::OrderCancelled => 'Order cancelled',
        };
    }

    /**
     * Reasons a staff member may pick on the variant form. The order reasons
     * are written by the order transaction, never chosen by hand.
     *
     * @return array<int, self>
     */
    public static function staffSelectable(): array
    {
        return [self::Delivery, self::Stocktake, self::Damage, self::Return, self::Correction];
    }
}
