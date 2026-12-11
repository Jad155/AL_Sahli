<?php

namespace App\Enums;

enum ReturnSettlement: string
{
    case Refund = 'refund';
    case StoreCredit = 'store_credit';
    case Deferred = 'deferred'; // الحساب لما تطلع الفاتورة الجديدة (invoices/{id}/reissue)
}
