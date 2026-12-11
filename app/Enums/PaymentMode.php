<?php

namespace App\Enums;

enum PaymentMode: string
{
    case Full = 'full';
    case Partial = 'partial';
    case Debt = 'debt';
}