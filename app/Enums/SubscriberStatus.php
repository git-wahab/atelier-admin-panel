<?php

namespace App\Enums;

enum SubscriberStatus: string
{
    case Subscribed = 'subscribed';
    case Unsubscribed = 'unsubscribed';

    public function label(): string
    {
        return match ($this) {
            self::Subscribed => 'Subscribed',
            self::Unsubscribed => 'Unsubscribed',
        };
    }

    /**
     * The attention tones, not the order ones: `status-*` is named per order
     * state and means nothing outside one.
     */
    public function badgeVariant(): string
    {
        return match ($this) {
            self::Subscribed => 'success',
            self::Unsubscribed => 'neutral',
        };
    }
}
