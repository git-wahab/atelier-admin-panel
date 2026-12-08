<?php

namespace App\Enums;

enum CancellationReason: string
{
    case CustomerRequest = 'customer_request';
    case NoPayment = 'no_payment';
    case NoConfirmation = 'no_confirmation';
    case OutOfStock = 'out_of_stock';
    case FraudSuspected = 'fraud_suspected';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::CustomerRequest => 'Customer request',
            self::NoPayment => 'No payment received',
            self::NoConfirmation => 'No confirmation received',
            self::OutOfStock => 'Out of stock',
            self::FraudSuspected => 'Fraud suspected',
            self::Other => 'Other',
        };
    }

    /**
     * What the customer is told, which is not always what staff recorded.
     *
     * A cancellation email carries the reason, and two of these must not go
     * out in the shop's own words: accusing a customer of fraud in writing is
     * a liability whether or not the suspicion was right, and "out of stock"
     * is the shop's failure rather than a neutral fact. The internal reason
     * stays on the order's audit trail, where it belongs.
     */
    public function customerExplanation(): string
    {
        return match ($this) {
            self::CustomerRequest => 'You asked us to cancel it.',
            self::NoPayment => 'We did not receive payment for it.',
            self::NoConfirmation => 'We did not receive confirmation for your order.',
            self::OutOfStock => 'We were not able to make it after all, and we are sorry.',
            self::FraudSuspected, self::Other => 'We were not able to complete it.',
        };
    }
}
