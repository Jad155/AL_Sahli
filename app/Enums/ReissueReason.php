<?php

namespace App\Enums;

/** سبب إصدار فاتورة جديدة بدل فاتورة قديمة */
enum ReissueReason: string
{
    case Return = 'return';         // الزبون رجّع عناصر
    case Settlement = 'settlement'; // الزبون سدّد من دينه

    public function label(): string
    {
        return match ($this) {
            self::Return => 'مرتجع',
            self::Settlement => 'تسديد دين',
        };
    }
}
