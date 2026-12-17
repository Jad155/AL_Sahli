<?php

namespace App\Enums;

enum PurchaseInvoiceStatus: string
{
    case Final = 'final';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Final => 'مُدخلة للمستودع',
            self::Cancelled => 'ملغاة',
        };
    }
}
