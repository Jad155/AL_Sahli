<?php

namespace App\Enums;

enum StockSource: string
{
    case Manual = 'manual';
    case Invoice = 'invoice';
    case Ai = 'ai';
    case Purchase = 'purchase'; // فاتورة شراء
}
