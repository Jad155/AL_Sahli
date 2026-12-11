<?php

namespace App\Enums;

enum ReturnSettlement: string
{
    case Refund = 'refund';
    case StoreCredit = 'store_credit';
}