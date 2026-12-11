<?php

namespace App\Enums;

enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Final = 'final';
    case Cancelled = 'cancelled';
}