<?php

namespace App\Enums;

enum OrderStatus: string
{
    case AwaitingConfirmation = 'awaiting_confirmation';
    case ReadyToDelivery = 'ready_to_delivery';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    /**
     * The statuses this status may legally transition into.
     *
     * Enforced at the model rather than by which buttons render, because a
     * state machine guarded only by the interface is not guarded at all.
     *
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::AwaitingConfirmation => [self::ReadyToDelivery, self::Cancelled],
            self::ReadyToDelivery => [self::Shipped, self::Cancelled],
            self::Shipped => [self::Delivered],
            self::Delivered => [self::Refunded],
            self::Cancelled, self::Refunded => [],
        };
    }

    public static function historyLabel(string $status): string
    {
        return match ($status) {
            'awaiting_payment' => 'Awaiting payment',
            'paid' => 'Paid',
            default => self::from($status)->label(),
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::AwaitingConfirmation, self::ReadyToDelivery, self::Shipped], strict: true);
    }

    public function label(): string
    {
        return match ($this) {
            self::AwaitingConfirmation => 'Awaiting Confirmation',
            self::ReadyToDelivery => 'Ready to Delivery',
            self::Delivered => 'Delivered',
            self::Shipped => 'Shipped',
            self::Cancelled => 'Cancelled',
            self::Refunded => 'Refunded',
        };
    }

    /**
     * The tone the admin badge renders this status in. Kept here so the
     * mapping lives in one place rather than on each screen that shows it.
     */
    public function badgeVariant(): string
    {
        return match ($this) {
            self::AwaitingConfirmation => 'awaiting',
            self::ReadyToDelivery, self::Delivered => 'paid',
            self::Shipped => 'shipped',
            self::Cancelled => 'cancelled',
            self::Refunded => 'refunded',
        };
    }
}
