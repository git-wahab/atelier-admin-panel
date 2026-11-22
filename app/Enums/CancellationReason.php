<?php

namespace App\Enums;

enum CancellationReason: string
{
    case CustomerRequest = 'customer_request';
    case NoPayment = 'no_payment';
    case OutOfStock = 'out_of_stock';
    case FraudSuspected = 'fraud_suspected';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::CustomerRequest => 'Customer request',
            self::NoPayment => 'No payment received',
            self::OutOfStock => 'Out of stock',
            self::FraudSuspected => 'Fraud suspected',
            self::Other => 'Other',
        };
    }
}
