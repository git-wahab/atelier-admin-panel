<?php

namespace App\Exceptions;

use App\Enums\OrderStatus;
use RuntimeException;

/**
 * Thrown when a status change is not legal from the order's current state.
 *
 * Transitions are idempotent by rejection rather than by repetition: marking
 * an already-paid order paid is an error, not a silent no-op, so a stuck click
 * cannot quietly produce two audit rows claiming different times.
 */
class IllegalOrderTransition extends RuntimeException
{
    public function __construct(
        public readonly OrderStatus $from,
        public readonly OrderStatus $to,
    ) {
        parent::__construct("An order cannot move from {$from->value} to {$to->value}.");
    }
}
