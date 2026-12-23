<?php

namespace App\Enums;

enum InvoiceAuditAction: string
{
    case Edit = 'edit';
    case Cancel = 'cancel';
    case Expire = 'expire';
    case PaymentVoid = 'payment_void';

    public function label(): string
    {
        return match ($this) {
            self::Edit => 'تعديل الفاتورة',
            self::Cancel => 'إلغاء الفاتورة',
            self::Expire => 'انتهت مدة المسودة',
            self::PaymentVoid => 'إبطال دفعة',
        };
    }
}
