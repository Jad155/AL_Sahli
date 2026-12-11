<?php

namespace App\Enums;

enum ReturnScanStatus: string
{
    case Returned = 'returned';                     // تم تنفيذ المرتجع مباشرة
    case NeedsConfirmation = 'needs_confirmation';  // اختر البند الصحيح من المرشحين
    case NotFound = 'not_found';                    // لم يتم التعرف على صنف من أصناف الفاتورة
}
