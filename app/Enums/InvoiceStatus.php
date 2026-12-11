<?php

namespace App\Enums;

enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Final = 'final';
    case Cancelled = 'cancelled';
    case Replaced = 'replaced'; // انلغت وطلعت بدالها فاتورة جديدة (مرتجع أو تسديد دين)

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'مسودة',
            self::Final => 'نهائية',
            self::Cancelled => 'ملغاة',
            self::Replaced => 'مستبدلة بفاتورة جديدة',
        };
    }
}
