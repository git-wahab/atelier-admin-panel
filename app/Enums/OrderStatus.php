<?php

namespace App\Enums;

enum OrderStatus: string
{
    case AwaitingPayment = 'awaiting_payment';
    case Paid = 'paid';
    case Shipped = 'shipped';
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
            self::AwaitingPayment => [self::Paid, self::Cancelled],
            self::Paid => [self::Shipped, self::Cancelled, self::Refunded],
            self::Shipped => [self::Refunded],
            self::Cancelled, self::Refunded => [],
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, $this->allowedTransitions(), strict: true);
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::AwaitingPayment, self::Paid, self::Shipped], strict: true);
    }

    public function label(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'Awaiting payment',
            self::Paid => 'Paid',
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
            self::AwaitingPayment => 'awaiting',
            self::Paid => 'paid',
            self::Shipped => 'shipped',
            self::Cancelled => 'cancelled',
            self::Refunded => 'refunded',
        };
    }
}
